<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class BindTabAuthenticationContext
{
    public function handle(Request $request, Closure $next, string $area): Response
    {
        $configuredGuards = config('auth.guards');
        $defaultGuard = config('auth.defaults.guard', 'web');
        $context = $request->request->get('context')
            ?? $request->header('X-Tab-Auth-Context')
            ?? $request->query('context')
            ?? $request->route('context');
        $routeName = $request->route()?->getName();
        $isLoginPage = in_array($routeName, ['guest.login', 'admin.login'], true);

        if ($isLoginPage && $request->isMethod('GET')) {
            $context = null;
        }

        if ($area === 'public' && ! in_array($routeName, ['guest.login', 'login.store'], true)) {
            $isContextAwareDocumentRoute = in_array($routeName, [
                'documents.public-verification',
                'documents.public-iml-download',
            ], true);
            $hasWorkspaceContext = is_string($context) && str_starts_with($context, 'w');

            if (! $isContextAwareDocumentRoute || ! $hasWorkspaceContext) {
                $context = null;
            }
        }

        if ($context === null && $isLoginPage && $request->isMethod('GET')) {
            $context = $this->newContext($area);
        }

        if ($context !== null) {
            abort_unless(is_string($context) && $this->isValidContext($context), 404);

            $contextArea = $this->contextArea($context);
            abort_unless($area === 'public' || $area === $contextArea, 404);
            $area = $contextArea;
            $guardName = 'tab_'.$area.'_'.substr($context, 1);
            $provider = $configuredGuards[$area === 'admin' ? 'admin' : 'web']['provider'] ?? 'users';

            config()->set("auth.guards.{$guardName}", [
                'driver' => 'session',
                'provider' => $provider,
            ]);

        } else {
            abort_unless(in_array($area, ['workspace', 'admin', 'public'], true), 404);
            $guardName = $area === 'admin' ? 'admin' : 'web';

            if ($area === 'public') {
                Auth::guard('web')->logout();
            }
        }

        if ($context !== null) {
            Auth::forgetGuards();
        }

        Auth::shouldUse($guardName);
        $request->attributes->set('tab_auth_guard', $guardName);
        $request->attributes->set('tab_auth_area', $area);
        $request->attributes->set('tab_auth_context', $context);

        try {
            $response = $next($request);

            if (
                $context !== null
                && $response->isRedirect()
            ) {
                $this->appendContextToRedirect($request, $response, $context);
            }

            return $response;
        } finally {
            if ($context !== null) {
                Auth::forgetGuards();
            }

            config()->set('auth.guards', $configuredGuards);
            config()->set('auth.defaults.guard', $defaultGuard);
            Auth::shouldUse($defaultGuard);
        }
    }

    private function newContext(string $area): string
    {
        return ($area === 'admin' ? 'a' : 'w').Str::uuid();
    }

    private function isValidContext(string $context): bool
    {
        return strlen($context) === 37
            && in_array($context[0], ['a', 'w'], true)
            && Str::isUuid(substr($context, 1));
    }

    private function contextArea(string $context): string
    {
        return $context[0] === 'a' ? 'admin' : 'workspace';
    }

    private function appendContextToRedirect(Request $request, Response $response, string $context): void
    {
        $location = $response->headers->get('Location');

        if ($location === null) {
            return;
        }

        $targetHost = parse_url($location, PHP_URL_HOST);

        if ($targetHost !== null && $targetHost !== $request->getHost()) {
            return;
        }

        $path = parse_url($location, PHP_URL_PATH) ?? '';
        $pathPattern = $context[0] === 'a'
            ? '#^/admin(?:/|$)#'
            : '#^/internal(?:/|$)#';

        if (preg_match($pathPattern, $path) !== 1 || ($context[0] === 'a' && $path === '/admin')) {
            return;
        }

        parse_str((string) parse_url($location, PHP_URL_QUERY), $query);

        if (($query['context'] ?? null) === $context) {
            return;
        }

        $fragment = parse_url($location, PHP_URL_FRAGMENT);
        $scheme = parse_url($location, PHP_URL_SCHEME);
        $host = parse_url($location, PHP_URL_HOST);
        $port = parse_url($location, PHP_URL_PORT);
        $query['context'] = $context;
        $target = $scheme !== null && $host !== null
            ? $scheme.'://'.$host.($port === null ? '' : ':'.$port).$path
            : $path;
        $target .= '?'.http_build_query($query);

        if ($fragment !== null) {
            $target .= '#'.$fragment;
        }

        $response->headers->set('Location', $target);
    }
}
