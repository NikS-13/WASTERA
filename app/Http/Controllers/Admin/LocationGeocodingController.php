<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;

class LocationGeocodingController extends Controller
{
    public function search(Request $request): JsonResponse
    {
        $data = $request->validate([
            'q' => ['required', 'string', 'min:1', 'max:2048'],
        ]);
        $query = trim($data['q']);
        $coordinates = $this->parseCoordinates($query);

        if ($coordinates === null && ($mapsUrl = $this->googleMapsUrl($query)) !== null) {
            $parts = parse_url($mapsUrl);
            $host = strtolower((string) ($parts['host'] ?? ''));

            if ($host === 'maps.app.goo.gl' || $host === 'goo.gl') {
                $mapsUrl = $this->resolveGoogleMapsShortLink($mapsUrl);

                if ($mapsUrl instanceof JsonResponse) {
                    return $mapsUrl;
                }
            }

            $coordinates = $this->parseGoogleMapsCoordinates($mapsUrl);

            if ($coordinates !== null) {
                return $this->searchCoordinates($coordinates[0], $coordinates[1]);
            }

            $query = $this->googleMapsSearchQuery($mapsUrl) ?? '';

            if ($query === '') {
                return response()->json([
                    'message' => 'Link Google Maps tidak memuat koordinat atau nama tempat yang dapat dicari. Coba salin link lokasi lengkap atau tempel koordinat.',
                ], 422);
            }
        }

        if ($coordinates !== null) {
            return $this->searchCoordinates($coordinates[0], $coordinates[1]);
        }

        $normalizedQuery = mb_strtolower(preg_replace('/\s+/', ' ', $query) ?? $query);
        $cacheKey = $this->cacheKey('search', $normalizedQuery);
        $cache = Cache::store('file');
        $results = $cache->get($cacheKey);

        if (is_array($results)) {
            return response()->json(['results' => $results]);
        }

        $response = $this->lookup('api', [
            'q' => $query,
            'limit' => 5,
            'lang' => 'default',
            'countrycode' => 'ID',
        ]);

        if ($response instanceof JsonResponse) {
            return $response;
        }

        $features = $response->json('features');

        if (! $response->successful() || ! is_array($features)) {
            return response()->json(['message' => 'Pencarian alamat sedang tidak tersedia. Coba kembali beberapa saat lagi.'], 502);
        }

        $isDetailedAddress = $this->isDetailedAddress($query);
        $results = collect($features)
            ->map(fn (mixed $feature): ?array => $this->formatFeature($feature))
            ->map(function (?array $place) use ($isDetailedAddress, $query): ?array {
                if ($place !== null && $isDetailedAddress) {
                    $place['address'] = $query;
                }

                return $place;
            })
            ->filter()
            ->values()
            ->all();

        $cache->put($cacheKey, $results, now()->addHours(12));

        return response()->json(['results' => $results]);
    }

    /**
     * @return array{float, float}|null
     */
    private function parseCoordinates(string $query): ?array
    {
        if (! preg_match('/^\s*\(?\s*(-?\d{1,5}(?:\.\d+)?)\s*[,;\s]\s*(-?\d{1,5}(?:\.\d+)?)\s*\)?\s*$/', $query, $matches)) {
            return null;
        }

        $latitude = round((float) $matches[1], 7);
        $longitude = round((float) $matches[2], 7);

        abort_if(
            $latitude < -90 || $latitude > 90 || $longitude < -180 || $longitude > 180,
            422,
            'Koordinat tidak valid. Gunakan format latitude, longitude, misalnya -6.200000, 106.816666.',
        );

        return [$latitude, $longitude];
    }

    private function isDetailedAddress(string $query): bool
    {
        $parts = array_filter(array_map('trim', explode(',', $query)));

        return mb_strlen($query) >= 35 && count($parts) >= 3;
    }

    private function googleMapsUrl(string $value): ?string
    {
        if (! filter_var($value, FILTER_VALIDATE_URL)) {
            return null;
        }

        $parts = parse_url($value);
        $host = strtolower((string) ($parts['host'] ?? ''));
        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $path = (string) ($parts['path'] ?? '');

        if (! $this->isGoogleMapsHost($host)
            || $scheme !== 'https'
            || isset($parts['user'])
            || isset($parts['pass'])
            || (isset($parts['port']) && $parts['port'] !== 443)) {
            return null;
        }

        $isShortLink = in_array($host, ['maps.app.goo.gl', 'goo.gl'], true);
        $isMapsPath = preg_match('~(?:^|/)maps(?:/|$)~i', $path) === 1;

        if (! $isShortLink && ! $isMapsPath && ! str_starts_with($host, 'maps.')) {
            return null;
        }

        return $value;
    }

    private function isGoogleMapsHost(string $host): bool
    {
        return in_array($host, ['maps.app.goo.gl', 'goo.gl'], true)
            || $host === 'google.com'
            || str_ends_with($host, '.google.com')
            || $host === 'google.co.id'
            || str_ends_with($host, '.google.co.id');
    }

    private function resolveGoogleMapsShortLink(string $url): string|JsonResponse
    {
        $cache = Cache::store('file');
        $cacheKey = $this->cacheKey('google-maps-link', $url);
        $cachedUrl = $cache->get($cacheKey);

        if (is_string($cachedUrl)) {
            return $cachedUrl;
        }

        for ($redirect = 0; $redirect < 5; $redirect++) {
            try {
                $response = Http::withOptions(['allow_redirects' => false])
                    ->withUserAgent(config('app.name').' location picker')
                    ->connectTimeout(3)
                    ->timeout(6)
                    ->get($url);
            } catch (ConnectionException) {
                return response()->json([
                    'message' => 'Link Google Maps tidak dapat dibuka. Periksa koneksi lalu coba kembali.',
                ], 503);
            }

            if ($response->status() < 300 || $response->status() >= 400) {
                if (! $response->successful()) {
                    return response()->json([
                        'message' => 'Link Google Maps tidak dapat dibuka. Pastikan link masih berlaku.',
                    ], 422);
                }

                $cache->put($cacheKey, $url, now()->addDays(7));

                return $url;
            }

            $location = $response->header('Location');

            if (! is_string($location) || trim($location) === '') {
                break;
            }

            if (str_starts_with($location, '//')) {
                $location = 'https:'.$location;
            } elseif (str_starts_with($location, '/')) {
                $location = 'https://'.parse_url($url, PHP_URL_HOST).$location;
            }

            $nextParts = parse_url($location);

            if (! is_array($nextParts)
                || strtolower((string) ($nextParts['scheme'] ?? '')) !== 'https'
                || ! $this->isGoogleMapsHost(strtolower((string) ($nextParts['host'] ?? '')))
                || isset($nextParts['user'])
                || isset($nextParts['pass'])
                || (isset($nextParts['port']) && $nextParts['port'] !== 443)) {
                return response()->json([
                    'message' => 'Link Google Maps mengarah ke alamat yang tidak didukung.',
                ], 422);
            }

            $nextHost = strtolower((string) $nextParts['host']);

            if (! in_array($nextHost, ['maps.app.goo.gl', 'goo.gl'], true)) {
                $cache->put($cacheKey, $location, now()->addDays(7));

                return $location;
            }

            $url = $location;
        }

        return response()->json([
            'message' => 'Link Google Maps tidak dapat diarahkan ke detail lokasi. Coba salin link lokasi lengkap atau tempel koordinat.',
        ], 422);
    }

    /**
     * @return array{float, float}|null
     */
    private function parseGoogleMapsCoordinates(string $url): ?array
    {
        $patterns = [
            '/!3d(-?\d+(?:\.\d+)?)!4d(-?\d+(?:\.\d+)?)/',
        ];

        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $url, $matches)) {
                return $this->parseCoordinates($matches[1].', '.$matches[2]);
            }
        }

        if (preg_match('/!2d(-?\d+(?:\.\d+)?)!3d(-?\d+(?:\.\d+)?)/', $url, $matches)) {
            return $this->parseCoordinates($matches[2].', '.$matches[1]);
        }

        $parts = parse_url($url);
        parse_str((string) ($parts['query'] ?? ''), $parameters);

        foreach (['query', 'q', 'll', 'destination', 'origin'] as $key) {
            if (isset($parameters[$key]) && is_string($parameters[$key])) {
                $coordinates = $this->parseCoordinates($parameters[$key]);

                if ($coordinates !== null) {
                    return $coordinates;
                }
            }
        }

        if ($this->googleMapsSearchQuery($url) !== null) {
            return null;
        }

        if (isset($parameters['center']) && is_string($parameters['center'])) {
            $coordinates = $this->parseCoordinates($parameters['center']);

            if ($coordinates !== null) {
                return $coordinates;
            }
        }

        // The @lat,lng segment is commonly the map viewport, not the selected place.
        if (preg_match('/@(-?\d+(?:\.\d+)?),\s*(-?\d+(?:\.\d+)?)/', $url, $matches)) {
            return $this->parseCoordinates($matches[1].', '.$matches[2]);
        }

        return null;
    }

    private function googleMapsSearchQuery(string $url): ?string
    {
        $parts = parse_url($url);
        parse_str((string) ($parts['query'] ?? ''), $parameters);

        foreach (['query', 'q', 'destination', 'origin'] as $key) {
            if (isset($parameters[$key]) && is_string($parameters[$key])) {
                $query = trim($parameters[$key]);

                if ($query !== '' && $this->parseCoordinates($query) === null) {
                    return $query;
                }
            }
        }

        if (preg_match('~^/maps/(?:search|place)/([^/?]+)~i', (string) ($parts['path'] ?? ''), $matches)) {
            $query = trim(str_replace('+', ' ', rawurldecode($matches[1])));

            return $query !== '' ? $query : null;
        }

        return null;
    }

    private function searchCoordinates(float $latitude, float $longitude): JsonResponse
    {
        $place = $this->reversePlace($latitude, $longitude);

        if ($place instanceof JsonResponse) {
            return $place;
        }

        if ($place === null) {
            return response()->json([
                'message' => 'Lokasi tidak ditemukan di Indonesia.',
            ], 422);
        }

        $coordinateLabel = sprintf('Koordinat: %.7f, %.7f', $latitude, $longitude);
        $label = $place['address'] !== '' ? $place['address'] : ($place['name'] ?: $coordinateLabel);

        return response()->json([
            'results' => [[
                ...$place,
                'label' => $label,
                'address' => $place['address'] !== '' ? $place['address'] : null,
                'latitude' => $latitude,
                'longitude' => $longitude,
            ]],
        ]);
    }

    public function reverse(Request $request): JsonResponse
    {
        $data = $request->validate([
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
        ]);

        $place = $this->reversePlace((float) $data['latitude'], (float) $data['longitude']);

        if ($place instanceof JsonResponse) {
            return $place;
        }

        if ($place === null) {
            return response()->json(['message' => 'Lokasi tidak ditemukan di Indonesia. Pilih titik di dalam wilayah Indonesia.'], 404);
        }

        return response()->json([
            'label' => $place['address'] !== '' ? $place['address'] : $place['name'],
            'name' => $place['name'],
            'address' => $place['address'],
            'country_code' => $place['country_code'],
            'detail_warning' => $place['detail_warning'] ?? null,
        ]);
    }

    /**
     * @return array{label:string, name:string, address:string, country_code:string, latitude:float, longitude:float}|JsonResponse|null
     */
    private function reversePlace(float $latitude, float $longitude): array|JsonResponse|null
    {
        $coordinateKey = rtrim((string) config('services.location_geocoding.reverse_url'), '/').':'
            .number_format($latitude, 7, '.', '').','.number_format($longitude, 7, '.', '');
        $cacheKey = $this->cacheKey('reverse-detailed-v1', $coordinateKey);
        $cache = Cache::store('file');
        $place = $cache->get($cacheKey);

        if (is_array($place)) {
            return $place;
        }

        $detailedResponse = $this->lookupDetailedAddress($latitude, $longitude);

        if ($detailedResponse instanceof JsonResponse) {
            return $detailedResponse;
        }

        if ($detailedResponse->successful()) {
            $place = $this->formatDetailedAddress($detailedResponse->json());

            if ($place !== null) {
                $place['latitude'] = $latitude;
                $place['longitude'] = $longitude;
                $cache->put($cacheKey, $place, now()->addDays(30));

                return $place;
            }
        } elseif ($detailedResponse->status() !== 404) {
            return response()->json([
                'message' => 'Alamat rinci tidak dapat dicari sekarang. Coba kembali beberapa saat lagi.',
            ], 502);
        }

        $response = $this->lookup('reverse', [
            'lat' => $latitude,
            'lon' => $longitude,
            'lang' => 'default',
        ]);

        if ($response instanceof JsonResponse) {
            return $response;
        }

        $features = $response->json('features');

        if (! $response->successful() || ! is_array($features)) {
            return response()->json(['message' => 'Alamat tidak dapat dicari sekarang. Coba kembali beberapa saat lagi.'], 502);
        }

        $place = $this->formatFeature($features[0] ?? null);

        if ($place !== null) {
            $place['detail_warning'] = 'Data peta tidak menyediakan alamat rinci untuk titik ini. Periksa dan lengkapi nomor jalan atau RT/RW secara manual bila diperlukan.';
            $place['latitude'] = $latitude;
            $place['longitude'] = $longitude;
            $cache->put($cacheKey, $place, now()->addDays(7));
        }

        return $place;
    }

    /**
     * @return array{label:string, name:string, address:string, country_code:string}|null
     */
    private function formatDetailedAddress(mixed $place): ?array
    {
        if (! is_array($place) || ! is_array($place['address'] ?? null)) {
            return null;
        }

        $address = $place['address'];

        if (strtolower((string) ($address['country_code'] ?? '')) !== 'id') {
            return null;
        }

        $street = $this->firstAddressValue($address, ['road', 'pedestrian', 'residential', 'footway', 'path']);
        $houseNumber = $this->firstAddressValue($address, ['house_number', 'housenumber']);
        $streetLine = trim(implode(' ', array_filter([$street, $houseNumber])));
        $stateLine = trim(implode(' ', array_filter([
            $this->firstAddressValue($address, ['state']),
            $this->firstAddressValue($address, ['postcode']),
        ])));
        $parts = array_filter([
            $this->firstAddressValue($address, ['name']) ?: ($place['name'] ?? null),
            $streetLine,
            $this->firstAddressValue($address, ['neighbourhood', 'industrial', 'quarter']),
            $this->firstAddressValue($address, ['suburb']),
            $this->firstAddressValue($address, ['city_district']),
            $this->firstAddressValue($address, ['village']),
            $this->firstAddressValue($address, ['town']),
            $this->firstAddressValue($address, ['city']),
            $this->firstAddressValue($address, ['municipality']),
            $this->firstAddressValue($address, ['county']),
            $this->firstAddressValue($address, ['state_district']),
            $stateLine,
            $this->firstAddressValue($address, ['country']),
        ], fn (mixed $part): bool => is_string($part) && trim($part) !== '');
        $parts = array_values(array_unique($parts));
        $fullAddress = implode(', ', $parts);

        if ($fullAddress === '') {
            return null;
        }

        $name = $this->firstAddressValue($address, ['name'])
            ?: (is_string($place['name'] ?? null) ? trim($place['name']) : '')
            ?: $streetLine
            ?: $fullAddress;

        return [
            'label' => $fullAddress,
            'name' => $name,
            'address' => $fullAddress,
            'country_code' => 'ID',
        ];
    }

    /**
     * @param array<string, mixed> $address
     * @param list<string> $keys
     */
    private function firstAddressValue(array $address, array $keys): string
    {
        foreach ($keys as $key) {
            if (isset($address[$key]) && is_string($address[$key]) && trim($address[$key]) !== '') {
                return trim($address[$key]);
            }
        }

        return '';
    }

    /**
     * @return array{label:string, name:string, address:string, country_code:string, latitude:float, longitude:float}|null
     */
    private function formatFeature(mixed $feature): ?array
    {
        if (! is_array($feature)) {
            return null;
        }

        $properties = $feature['properties'] ?? null;
        $coordinates = $feature['geometry']['coordinates'] ?? null;

        if (! is_array($properties) || ! is_array($coordinates)
            || ! isset($coordinates[0], $coordinates[1])
            || ! is_numeric($coordinates[0]) || ! is_numeric($coordinates[1])) {
            return null;
        }

        if (strtoupper((string) ($properties['countrycode'] ?? '')) !== 'ID') {
            return null;
        }

        $longitude = (float) $coordinates[0];
        $latitude = (float) $coordinates[1];

        if ($latitude < -90 || $latitude > 90 || $longitude < -180 || $longitude > 180) {
            return null;
        }

        $street = trim(implode(' ', array_filter([
            $properties['housenumber'] ?? null,
            $properties['street'] ?? null,
        ], fn (mixed $part): bool => is_string($part) && trim($part) !== '')));
        $name = $this->firstPlaceName($properties);
        $addressParts = array_filter([
            $street,
            $properties['postcode'] ?? null,
            $properties['city'] ?? null,
            $properties['district'] ?? null,
            $properties['county'] ?? null,
            $properties['state'] ?? null,
            $properties['country'] ?? null,
        ], fn (mixed $part): bool => is_string($part) && trim($part) !== '');
        $addressParts = array_values(array_unique(array_filter(
            $addressParts,
            fn (string $part): bool => mb_strtolower(trim($part)) !== mb_strtolower(trim($name)),
        )));
        $address = implode(', ', $addressParts);

        if ($name === '') {
            $name = $address;
        }

        if ($name === '' && $address === '') {
            return null;
        }

        return [
            'label' => $name,
            'name' => $name,
            'address' => $address,
            'country_code' => 'ID',
            'latitude' => $latitude,
            'longitude' => $longitude,
        ];
    }

    /**
     * @param array<string, mixed> $properties
     */
    private function firstPlaceName(array $properties): string
    {
        foreach (['name', 'street', 'city', 'district', 'county', 'state', 'country'] as $key) {
            if (isset($properties[$key]) && is_string($properties[$key]) && trim($properties[$key]) !== '') {
                return trim($properties[$key]);
            }
        }

        return '';
    }

    /**
     * @param array<string, int|float|string> $query
     */
    private function lookup(string $endpoint, array $query): Response|JsonResponse
    {
        try {
            $response = RateLimiter::attempt(
                'wastera-photon-geocoding',
                3,
                fn (): Response => Http::acceptJson()
                    ->withUserAgent(config('app.name').' location picker ('.config('app.url').')')
                    ->connectTimeout(3)
                    ->timeout(6)
                    ->get(rtrim((string) config('services.location_geocoding.url'), '/').'/'.$endpoint, $query),
                1,
            );
        } catch (ConnectionException) {
            return response()->json(['message' => 'Layanan pencarian lokasi tidak dapat dihubungi. Periksa koneksi lalu coba kembali.'], 503);
        }

        if ($response === false) {
            return response()->json([
                'message' => 'Pencarian lokasi sedang padat. Tunggu sebentar lalu coba kembali.',
                'retry_after' => RateLimiter::availableIn('wastera-photon-geocoding'),
            ], 429);
        }

        if ($response->tooManyRequests()) {
            $retryAfter = $response->header('Retry-After');

            return response()->json([
                'message' => 'Layanan pencarian lokasi sedang membatasi permintaan. Coba kembali sebentar lagi.',
                'retry_after' => max(1, (int) ($retryAfter !== '' ? $retryAfter : '1')),
            ], 429);
        }

        return $response;
    }

    private function lookupDetailedAddress(float $latitude, float $longitude): Response|JsonResponse
    {
        $rateLimiterKey = 'wastera-nominatim-reverse-geocoding';

        if (RateLimiter::tooManyAttempts($rateLimiterKey, 1)) {
            return response()->json([
                'message' => 'Pencarian alamat rinci sedang dibatasi. Coba kembali sebentar lagi.',
                'retry_after' => max(1, RateLimiter::availableIn($rateLimiterKey)),
            ], 429);
        }

        try {
            $response = RateLimiter::attempt(
                $rateLimiterKey,
                1,
                fn (): Response => Http::acceptJson()
                    ->withUserAgent(config('app.name').' reverse geocoding ('.config('app.url').')')
                    ->withHeader('Referer', (string) config('app.url'))
                    ->connectTimeout(3)
                    ->timeout(6)
                    ->get(rtrim((string) config('services.location_geocoding.reverse_url'), '/').'/reverse', [
                        'format' => 'jsonv2',
                        'lat' => $latitude,
                        'lon' => $longitude,
                        'zoom' => 18,
                        'addressdetails' => 1,
                        'accept-language' => 'id',
                    ]),
                2,
            );
        } catch (ConnectionException) {
            return response()->json([
                'message' => 'Layanan pencarian alamat rinci tidak dapat dihubungi. Periksa koneksi lalu coba kembali.',
            ], 503);
        }

        if ($response === false) {
            return response()->json([
                'message' => 'Pencarian alamat rinci sedang dibatasi. Coba kembali sebentar lagi.',
                'retry_after' => max(1, RateLimiter::availableIn($rateLimiterKey)),
            ], 429);
        }

        if ($response->tooManyRequests()) {
            $retryAfter = $response->header('Retry-After');

            return response()->json([
                'message' => 'Layanan pencarian alamat rinci sedang membatasi permintaan. Coba kembali sebentar lagi.',
                'retry_after' => max(1, (int) ($retryAfter !== '' ? $retryAfter : '1')),
            ], 429);
        }

        if ($response->tooManyRequests()) {
            $retryAfter = $response->header('Retry-After');

            return response()->json([
                'message' => 'Layanan pencarian alamat rinci sedang membatasi permintaan. Coba kembali sebentar lagi.',
                'retry_after' => max(1, (int) ($retryAfter !== '' ? $retryAfter : '1')),
            ], 429);
        }

        return $response;
    }

    private function cacheKey(string $operation, string $value): string
    {
        return 'location-geocoding:photon-id-v1:'.$operation.':'.hash('sha256', $value);
    }
}
