<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\AccessPermission;
use App\Models\EducationQuizQuestion;
use App\Models\PublicContent;
use App\Models\TonnageSimulatorSetting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PublicEducationTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_sitemap_contains_only_public_pages_and_published_articles(): void
    {
        $published = PublicContent::create([
            'type' => 'article',
            'title' => 'Artikel Sitemap Publik',
            'slug' => 'artikel-sitemap-publik',
            'category' => 'Informasi',
            'is_published' => true,
            'published_at' => now()->subDay(),
        ]);

        PublicContent::create([
            'type' => 'article',
            'title' => 'Artikel Draft',
            'slug' => 'artikel-draft',
            'category' => 'Informasi',
            'is_published' => false,
            'published_at' => null,
        ]);

        $response = $this->get('/sitemap.xml')
            ->assertOk()
            ->assertHeader('Content-Type', 'application/xml; charset=UTF-8');

        $xml = $response->getContent();
        $this->assertStringStartsWith('<?xml', $xml);
        $this->assertStringContainsString('xmlns="http://www.sitemaps.org/schemas/sitemap/0.9"', $xml);
        $this->assertStringContainsString('<loc>https://wastera.web.id/</loc>', $xml);
        $this->assertStringContainsString('<loc>https://wastera.web.id/artikel-informasi/artikel-sitemap-publik</loc>', $xml);
        $this->assertStringNotContainsString('/masuk', $xml);
        $this->assertStringNotContainsString('/admin', $xml);
        $this->assertStringNotContainsString('/internal/', $xml);
        $this->assertStringNotContainsString('artikel-draft', $xml);

        $document = simplexml_load_string($xml);
        $this->assertNotFalse($document);
        $expectedLastMod = $published->published_at->timezone('UTC')->toDateString();
        $this->assertStringContainsString('<lastmod>'.$expectedLastMod.'</lastmod>', $xml);
    }

    public function test_education_pages_are_available_to_visitors_without_sign_in(): void
    {
        foreach ([
            'guest.education',
            'guest.digitalization',
            'guest.classification',
            'guest.management-guide',
            'guest.glossary',
            'guest.regulations',
            'guest.tonnage-simulator',
            'guest.quiz',
            'guest.videos',
            'guest.articles',
        ] as $routeName) {
            $this->get(route($routeName))->assertOk();
        }
    }

    public function test_public_navigation_uses_login_and_recap_shows_structure_without_sample_figures(): void
    {
        $home = $this->get(route('guest.home'))
            ->assertOk()
            ->assertSee('Informasi Limbah')
            ->assertSee('Artikel &amp; Informasi', false)
            ->assertSee('Kontak')
            ->assertSee('Login')
            ->assertDontSee('>Masuk</a>', false);

        $this->assertStringContainsString(route('guest.waste-info'), $home->getContent());
        $this->assertStringContainsString(route('guest.articles'), $home->getContent());
        $this->assertStringContainsString(route('guest.contact'), $home->getContent());

        $this->get(route('guest.recap'))
            ->assertOk()
            ->assertSee('RINGKASAN REKAPITULASI')
            ->assertSee('Total tonase')
            ->assertSee('Non-B3')
            ->assertDontSee('DATA CONTOH')
            ->assertDontSee('ILUSTRASI CONTOH')
            ->assertDontSee('128,4')
            ->assertDontSee('46,8')
            ->assertDontSee('81,6');

        $this->get(route('guest.help.center'))
            ->assertOk()
            ->assertSee('Login')
            ->assertDontSee('Seluruh angka menggunakan data contoh.');
    }

    public function test_digitalization_hub_groups_education_links_away_from_the_primary_navigation(): void
    {
        $homeResponse = $this->get(route('guest.home'))->assertOk();
        $primaryNavigation = \Illuminate\Support\Str::between(
            $homeResponse->getContent(),
            '<nav class="primary-nav" id="primary-navigation"',
            '</nav>',
        );

        $this->assertStringContainsString(route('guest.digitalization'), $primaryNavigation);
        $this->assertStringContainsString('Digitalisasi &amp; Edukasi', $primaryNavigation);
        $this->assertStringNotContainsString(route('guest.management-guide'), $primaryNavigation);
        $this->assertMatchesRegularExpression(
            '/<div class="nav-login-cluster">\s*<a class="nav-login"[^>]*>\s*<svg class="nav-login-seal" aria-hidden="true" focusable="false" viewBox="0 0 100 100" preserveAspectRatio="none">.*?<path class="nav-login-rope-core" d="M0 73L27 94H73L100 73 M50 94V100"><\/path>.*?<\/svg>\s*<span class="nav-login-label">Login<\/span>\s*<\/a>\s*<span class="nav-login-tether" aria-hidden="true"><\/span>\s*<a class="nav-digitalization[^"]*"[^>]*>/s',
            $primaryNavigation,
        );
        $this->assertStringNotContainsString(route('guest.education'), $primaryNavigation);
        $this->assertStringNotContainsString(route('guest.videos'), $primaryNavigation);
        $navigationEnd = strpos($homeResponse->getContent(), '</nav>', strpos($homeResponse->getContent(), '<nav class="primary-nav"'));
        $guidePosition = strpos($homeResponse->getContent(), 'class="user-guide-trigger"');
        $this->assertNotFalse($navigationEnd);
        $this->assertNotFalse($guidePosition);
        $this->assertGreaterThan($navigationEnd, $guidePosition);

        $hubResponse = $this->get(route('guest.digitalization'));
        $hubResponse
            ->assertOk()
            ->assertSee('TARIK KARTU BELAJAR')
            ->assertSee('digital-world-scene', false)
            ->assertSee('pixel-world-character', false)
            ->assertSee('Digitalisasi & Edukasi')
            ->assertSee('pixel-map-icon', false)
            ->assertDontSee('▦')
            ->assertSee('Klasifikasi')
            ->assertSee('Panduan Pengelolaan')
            ->assertSee('Regulasi')
            ->assertSee('Acak 3 kartu')
            ->assertSee('data-draw-reading-cards', false)
            ->assertSee('Pilihan kartu disimpan sementara di tab ini')
            ->assertSee('aria-label="Navigasi Digitalisasi dan Edukasi"', false)
            ->assertSee(route('guest.management-guide'), false)
            ->assertSee(route('guest.quiz'), false);

        $hubHtml = $hubResponse->getContent();
        $this->assertSame(8, preg_match_all('/\bdata-reading-card(?:\s|>)/', $hubHtml));
        $this->assertSame(8, substr_count($hubHtml, 'data-reading-card-link'));
        $this->assertSame(8, substr_count($hubHtml, 'data-reading-title'));
        $this->assertSame(8, substr_count($hubHtml, 'class="reading-card-front"'));
        $this->assertSame(8, substr_count($hubHtml, 'tabindex="-1" hidden'));
        $this->assertStringNotContainsString('→', $hubHtml);
        $this->assertStringNotContainsString('↗', $hubHtml);
        $this->assertStringNotContainsString('▶', $hubHtml);
        $this->assertSame(12, substr_count($hubHtml, 'pixel-action-marker'));
        $this->assertSame(8, PublicContent::query()->where('type', 'digitalization')->count());
        $this->assertDatabaseHas('public_contents', [
            'type' => 'digitalization',
            'slug' => 'education',
            'title' => 'Kenali Limbah',
            'is_published' => true,
        ]);

        $this->get(route('guest.education'))
            ->assertOk()
            ->assertSee('aria-label="Navigasi Digitalisasi dan Edukasi"', false);
    }

    public function test_every_digital_education_destination_uses_the_pixel_navigation_theme(): void
    {
        foreach ([
            'guest.digitalization' => 'education-topic-hub',
            'guest.education' => 'education-topic-basics',
            'guest.classification' => 'education-topic-classification',
            'guest.videos' => 'education-topic-video',
            'guest.management-guide' => 'education-topic-guide',
            'guest.glossary' => 'education-topic-glossary',
            'guest.regulations' => 'education-topic-regulations',
            'guest.tonnage-simulator' => 'education-topic-tonnage',
            'guest.quiz' => 'education-topic-quiz',
        ] as $routeName => $topicClass) {
            $this->get(route($routeName))
                ->assertOk()
                ->assertSee("class=\"digital-education-page {$topicClass}\"", false)
                ->assertSee('<svg viewBox="0 0 8 9" width="16" height="18" shape-rendering="crispEdges"', false)
                ->assertSee('user-guide-pixel-close', false)
                ->assertSee('PETA MATERI')
                ->assertSee('Panduan Pengelolaan')
                ->assertSee('data-reading-return-panel', false)
                ->assertSee('data-reading-return-link', false)
                ->assertSee('hidden aria-label="Kembali ke kartu belajar"', false);
        }
    }

    public function test_education_controls_use_pixel_art_icons_instead_of_unicode_arrows(): void
    {
        $this->get(route('guest.education'))
            ->assertOk()
            ->assertSee('class="pixel-action-marker"', false)
            ->assertSee('M27 8h10v32H27zM27 46h10v10H27z', false)
            ->assertSee('M8 30h12v12h8v-8h8v-8h8v-8h12v12h-8v8h-8v8h-8v8H20v-8h-8V42H8z', false)
            ->assertDontSee('>↗</span>', false)
            ->assertDontSee('→');

        $this->get(route('guest.classification'))
            ->assertOk()
            ->assertSee('shape-rendering="crispEdges"', false)
            ->assertDontSee('♨')
            ->assertDontSee('☠')
            ->assertDontSee('⚗');

        $this->get(route('guest.videos'))
            ->assertOk()
            ->assertSee('pixel-play-icon', false)
            ->assertDontSee('▶');

        $this->get(route('guest.tonnage-simulator'))
            ->assertOk()
            ->assertSee('data-local-form', false)
            ->assertSee('class="pixel-action-marker"', false)
            ->assertDontSee('→');

        $this->get(route('guest.quiz'))
            ->assertOk()
            ->assertSee('pixel-quiz-icon-clock', false)
            ->assertSee('pixel-quiz-icon-book', false)
            ->assertSee('class="pixel-action-marker"', false)
            ->assertDontSee('→')
            ->assertDontSee('◷')
            ->assertDontSee('✦');

        $this->get(route('guest.regulations'))
            ->assertOk()
            ->assertSee('class="pixel-action-marker"', false)
            ->assertDontSee('↗');
    }

    public function test_education_quiz_renders_the_round_based_pixel_game_controls(): void
    {
        $response = $this->get(route('guest.quiz'))
            ->assertOk()
            ->assertSee('ARENA KUIS WASTERA')
            ->assertSee('data-quiz-start-button', false)
            ->assertSee('data-quiz-game', false)
            ->assertSee('data-quiz-timer', false)
            ->assertSee('data-quiz-progress', false)
            ->assertSee('data-quiz-score', false)
            ->assertSee('data-quiz-streak', false)
            ->assertSee('data-quiz-feedback', false)
            ->assertSee('data-quiz-next', false)
            ->assertSee('data-quiz-result', false)
            ->assertSee('Mulai misi')
            ->assertSee('<strong data-quiz-seconds-label>20</strong> detik / soal', false);

        $this->assertSame(5, substr_count($response->getContent(), 'data-correct='));
    }

    public function test_only_published_articles_are_visible_and_search_is_applied(): void
    {
        PublicContent::create([
            'type' => 'article',
            'title' => 'Panduan pemilahan yang benar',
            'slug' => 'panduan-pemilahan',
            'category' => 'Pengelolaan',
            'summary' => 'Langkah pemilahan limbah industri.',
            'body' => 'Isi materi yang telah ditinjau.',
            'is_published' => true,
            'published_at' => now()->subMinute(),
        ]);
        PublicContent::create([
            'type' => 'article',
            'title' => 'Draft internal tidak tampil',
            'slug' => 'draft-internal',
            'category' => 'Draft',
            'summary' => 'Belum diterbitkan.',
            'body' => 'Materi draft.',
            'is_published' => false,
        ]);

        $this->get(route('guest.articles', ['q' => 'pemilahan']))
            ->assertOk()
            ->assertSee('Panduan pemilahan yang benar')
            ->assertDontSee('Draft internal tidak tampil');

        $this->get(route('guest.articles.show', 'draft-internal'))->assertNotFound();
    }

    public function test_invalid_youtube_url_does_not_render_an_empty_player(): void
    {
        PublicContent::create([
            'type' => 'video',
            'title' => 'Video dengan tautan tidak valid',
            'slug' => 'video-tautan-tidak-valid',
            'category' => 'K3',
            'summary' => 'Tautan ini sengaja tidak valid.',
            'youtube_url' => 'https://example.com/video',
            'is_published' => true,
            'published_at' => now()->subMinute(),
        ]);

        $this->get(route('guest.videos'))
            ->assertOk()
            ->assertSee('Tautan video belum valid, pemutar tidak tersedia.')
            ->assertDontSee('youtube-nocookie.com/embed/');
    }

    public function test_video_filter_shows_only_the_selected_category(): void
    {
        foreach ([
            ['title' => 'Dasar penanganan limbah', 'slug' => 'dasar-penanganan-limbah', 'category' => 'K3'],
            ['title' => 'Mengenal rekapitulasi', 'slug' => 'mengenal-rekapitulasi', 'category' => 'Sistem'],
        ] as $video) {
            PublicContent::create($video + [
                'type' => 'video',
                'summary' => 'Video edukasi untuk pengunjung.',
                'youtube_url' => 'https://youtu.be/AbCdEfGh123',
                'is_published' => true,
                'published_at' => now()->subMinute(),
            ]);
        }

        $this->get(route('guest.videos', ['category' => 'K3']))
            ->assertOk()
            ->assertSee('Dasar penanganan limbah')
            ->assertDontSee('Mengenal rekapitulasi');
    }

    public function test_admin_content_editor_requires_settings_permission_and_can_publish_content(): void
    {
        $unauthorizedAdmin = User::factory()->create([
            'role' => Role::Admin,
            'is_active' => true,
            'is_super_admin' => false,
        ]);
        $settingsPermission = AccessPermission::query()->firstOrCreate(
            ['key' => 'settings.manage'],
            [
                'label' => 'Mengelola konfigurasi sistem',
                'group' => 'Administrasi sistem',
                'is_system' => true,
                'is_administrator_only' => true,
            ],
        );
        $unauthorizedAdmin->permissionOverrides()->attach($settingsPermission->getKey(), ['is_granted' => false]);

        $this->actingAs($unauthorizedAdmin, 'admin')
            ->get(route('admin.public-content.index'))
            ->assertForbidden();

        $administrator = User::factory()->create([
            'role' => Role::Admin,
            'is_active' => true,
            'is_super_admin' => true,
        ]);

        $this->actingAs($administrator, 'admin')
            ->get(route('admin.public-content.index'))
            ->assertOk()
            ->assertSee('Konten publik');

        $this->actingAs($administrator, 'admin')
            ->post(route('admin.public-content.store'), [
                'type' => 'article',
                'title' => 'Panduan pengurangan limbah',
                'slug' => 'panduan-pengurangan-limbah',
                'category' => 'Pengurangan Limbah',
                'summary' => 'Ringkasan materi yang dipublikasikan.',
                'body' => 'Isi edukasi yang sudah ditinjau.',
                'is_published' => '1',
            ])
            ->assertRedirect(route('admin.public-content.index'));

        $this->assertDatabaseHas('public_contents', [
            'slug' => 'panduan-pengurangan-limbah',
            'is_published' => true,
        ]);
    }

    public function test_digital_education_admin_pages_render_modal_editors_and_live_previews(): void
    {
        $administrator = User::factory()->create([
            'role' => Role::Admin,
            'is_active' => true,
            'is_super_admin' => true,
        ]);
        $this->actingAs($administrator, 'admin');

        $this->get(route('admin.public-content.index', ['type' => 'digitalization']))
            ->assertOk()
            ->assertSee('data-public-content-dialog', false)
            ->assertSee('data-open-public-content-modal', false)
            ->assertSee('data-live-education-preview', false)
            ->assertSee('data-education-live-frame', false)
            ->assertSee('data-education-preview-scroll', false)
            ->assertSee('data-preview-src-digitalization=', false)
            ->assertSee('data-delete-content-dialog', false);

        $this->get(route('admin.digital-education.quiz.index'))
            ->assertOk()
            ->assertSee('data-quiz-dialog', false)
            ->assertSee('data-open-quiz-modal', false)
            ->assertSee('data-quiz-live-frame', false)
            ->assertSee('data-delete-content-dialog', false);

        $this->get(route('admin.digital-education.simulator.edit'))
            ->assertOk()
            ->assertSee('data-simulator-dialog', false)
            ->assertSee('data-open-simulator-dialog', false)
            ->assertSee('data-simulator-live-frame', false)
            ->assertSee('data-preview-src=', false)
            ->assertSee('data-tonnage-preview-input="page_heading"', false);
    }

    public function test_seeded_education_content_is_listed_in_admin_and_rendered_on_public_pages(): void
    {
        $administrator = User::factory()->create([
            'role' => Role::Admin,
            'is_active' => true,
            'is_super_admin' => true,
        ]);
        $this->actingAs($administrator, 'admin');

        $this->get(route('admin.public-content.index', ['type' => 'education']))
            ->assertOk()
            ->assertSee('Limbah B3')
            ->assertSee('Kenali sumbernya');
        $this->get(route('admin.public-content.index', ['type' => 'classification']))
            ->assertOk()
            ->assertSee('Mudah menyala')
            ->assertSee('Sludge dari WWT');
        $this->get(route('admin.public-content.index', ['type' => 'guide']))
            ->assertOk()
            ->assertSee('Identifikasi dan pilah')
            ->assertSee('Serahkan kepada pengelola sesuai ketentuan');
        $this->get(route('admin.public-content.index', ['type' => 'glossary']))
            ->assertOk()
            ->assertSee('Manifest')
            ->assertSee('Netto');
        $this->get(route('admin.public-content.index', ['type' => 'regulation']))
            ->assertOk()
            ->assertSee('PP Nomor 22 Tahun 2021');

        $this->get(route('guest.education'))
            ->assertOk()
            ->assertSee('Limbah B3')
            ->assertSee('Kenali sumbernya');
        $this->get(route('guest.classification'))
            ->assertOk()
            ->assertSee('Mudah menyala')
            ->assertSee('Sludge dari WWT');
        $this->get(route('guest.management-guide'))
            ->assertOk()
            ->assertSee('Identifikasi dan pilah');
        $this->get(route('guest.glossary'))
            ->assertOk()
            ->assertSee('Manifest')
            ->assertSee('Netto');
        $this->get(route('guest.regulations'))
            ->assertOk()
            ->assertSee('PP Nomor 22 Tahun 2021');
    }

    public function test_quiz_time_setting_is_validated_saved_and_rendered(): void
    {
        $administrator = User::factory()->create([
            'role' => Role::Admin,
            'is_active' => true,
            'is_super_admin' => true,
        ]);
        $this->actingAs($administrator, 'admin');

        $this->get(route('admin.digital-education.quiz.index'))
            ->assertOk()
            ->assertSee('Waktu per soal (detik)');

        $this->post(route('admin.public-pages.content.save', ['quiz', 'settings']), [
            'content' => [
                'settings' => [
                    'seconds_per_question' => '45',
                ],
            ],
        ])->assertRedirect(route('admin.public-pages.index', 'quiz'));

        $this->get(route('guest.quiz'))
            ->assertOk()
            ->assertSee('data-quiz-seconds-per-question="45"', false)
            ->assertSee('<strong data-quiz-seconds-label>45</strong> detik / soal', false)
            ->assertSee('data-public-preview-section="arena settings"', false);

        $this->from(route('admin.digital-education.quiz.index'))
            ->post(route('admin.public-pages.content.save', ['quiz', 'settings']), [
                'content' => [
                    'settings' => [
                        'seconds_per_question' => '301',
                    ],
                ],
            ])
            ->assertSessionHasErrors('content.settings.seconds_per_question');
    }

    public function test_digitalization_draw_count_setting_is_validated_saved_and_rendered(): void
    {
        $administrator = User::factory()->create([
            'role' => Role::Admin,
            'is_active' => true,
            'is_super_admin' => true,
        ]);
        $this->actingAs($administrator, 'admin');

        $this->get(route('admin.public-content.index', ['type' => 'digitalization']))
            ->assertOk()
            ->assertSee('Jumlah kartu yang diacak')
            ->assertSee('data-draw-count');

        $deckSettings = collect(config('public-pages.digitalization.content.deck.fields'))
            ->map(static fn (array $field): string => (string) $field['default'])
            ->all();
        $deckSettings['draw_count'] = '5';

        $this->post(route('admin.public-pages.content.save', ['digitalization', 'deck']), [
            'content' => [
                'deck' => $deckSettings,
            ],
        ])->assertRedirect(route('admin.public-pages.index', 'digitalization'));

        $this->get(route('guest.digitalization'))
            ->assertOk()
            ->assertSee('data-draw-count="5"', false)
            ->assertSee('<span data-draw-count-label>5</span> kartu', false);

        $deckSettings['draw_count'] = '25';

        $this->from(route('admin.digital-education.quiz.index'))
            ->post(route('admin.public-pages.content.save', ['digitalization', 'deck']), [
                'content' => [
                    'deck' => $deckSettings,
                ],
            ])
            ->assertSessionHasErrors('content.deck.draw_count');
    }

    public function test_invalid_content_modal_submission_reopens_with_its_values(): void
    {
        $administrator = User::factory()->create([
            'role' => Role::Admin,
            'is_active' => true,
            'is_super_admin' => true,
        ]);

        $this->actingAs($administrator, 'admin')
            ->from(route('admin.public-content.index', ['type' => 'video']))
            ->post(route('admin.public-content.store', ['type' => 'video']), [
                '_modal_id' => 'create',
                'type' => 'video',
                'title' => 'Video uji',
                'slug' => 'video-uji',
                'category' => 'K3',
                'summary' => 'Ringkasan uji',
                'youtube_url' => 'https://example.com/watch?v=AbCdEfGh123',
            ])
            ->assertRedirect(route('admin.public-content.index', ['type' => 'video']))
            ->assertSessionHasErrors('youtube_url');

        $this->get(route('admin.public-content.index', ['type' => 'video']))
            ->assertOk()
            ->assertSee('data-open-education-modal-on-load', false)
            ->assertSee('Video uji');
    }

    public function test_admin_rejects_invalid_video_links_and_non_official_regulation_sources(): void
    {
        $administrator = User::factory()->create([
            'role' => Role::Admin,
            'is_active' => true,
            'is_super_admin' => true,
        ]);

        $this->actingAs($administrator, 'admin')
            ->from(route('admin.public-content.create'))
            ->post(route('admin.public-content.store'), [
                'type' => 'video',
                'title' => 'Video uji',
                'slug' => 'video-uji',
                'category' => 'K3',
                'summary' => 'Ringkasan uji',
                'youtube_url' => 'https://example.com/watch?v=AbCdEfGh123',
            ])
            ->assertRedirect(route('admin.public-content.create'))
            ->assertSessionHasErrors('youtube_url');

        $this->from(route('admin.public-content.create'))
            ->post(route('admin.public-content.store'), [
                'type' => 'regulation',
                'title' => 'Rujukan uji',
                'slug' => 'rujukan-uji',
                'category' => 'Regulasi',
                'summary' => 'Ringkasan uji',
                'body' => 'Isi uji',
                'youtube_url' => 'https://example.com/regulation',
            ])
            ->assertRedirect(route('admin.public-content.create'))
            ->assertSessionHasErrors('youtube_url');

        $this->assertDatabaseMissing('public_contents', ['slug' => 'video-uji']);
        $this->assertDatabaseMissing('public_contents', ['slug' => 'rujukan-uji']);
    }

    public function test_digitalization_cards_are_scoped_in_admin_and_render_when_published(): void
    {
        $administrator = User::factory()->create([
            'role' => Role::Admin,
            'is_active' => true,
            'is_super_admin' => true,
        ]);
        $this->actingAs($administrator, 'admin');

        $this->get(route('admin.public-content.index', ['type' => 'digitalization']))
            ->assertOk()
            ->assertSee('Kartu Digitalisasi & Edukasi')
            ->assertSee('Kenali Limbah');

        $this->post(route('admin.public-content.store', ['type' => 'digitalization']), [
            'type' => 'digitalization',
            'title' => 'Materi tambahan',
            'slug' => 'materi-tambahan',
            'category' => 'PANDUAN',
            'summary' => 'Kartu materi tambahan untuk pengunjung.',
            'body' => 'Informasi lebih lanjut.',
            'link_url' => route('guest.education'),
            'is_published' => '1',
        ])->assertRedirect(route('admin.public-content.index', ['type' => 'digitalization']));

        $card = PublicContent::query()->where('slug', 'materi-tambahan')->firstOrFail();
        $this->get(route('guest.digitalization'))
            ->assertOk()
            ->assertSee('Materi tambahan')
            ->assertSee('Kartu materi tambahan untuk pengunjung.')
            ->assertSee('data-reading-key="materi-tambahan"', false)
            ->assertSee('data-public-content-id="'.$card->id.'"', false);

        $this->from(route('admin.public-content.create', ['type' => 'digitalization']))
            ->post(route('admin.public-content.store', ['type' => 'digitalization']), [
                'type' => 'digitalization',
                'title' => 'Tautan luar',
                'slug' => 'tautan-luar',
                'category' => 'PANDUAN',
                'summary' => 'Tautan yang bukan domain WASTERA.',
                'body' => 'Informasi.',
                'link_url' => 'https://example.com',
            ])
            ->assertRedirect(route('admin.public-content.create', ['type' => 'digitalization']))
            ->assertSessionHasErrors('link_url');

        $this->assertDatabaseMissing('public_contents', ['slug' => 'tautan-luar']);
    }

    public function test_quiz_questions_can_be_managed_and_only_published_questions_are_rendered(): void
    {
        $administrator = User::factory()->create([
            'role' => Role::Admin,
            'is_active' => true,
            'is_super_admin' => true,
        ]);
        $this->actingAs($administrator, 'admin');

        $this->post(route('admin.digital-education.quiz.store'), [
            'question' => 'Apa yang harus diperiksa sebelum menentukan kategori limbah?',
            'option_a' => 'Sumber dan karakteristik limbah',
            'option_b' => 'Warna wadah saja',
            'option_c' => 'Nama kendaraan',
            'correct_option' => 'a',
            'explanation' => 'Penetapan mengikuti identifikasi dan ketentuan yang berlaku.',
            'sort_order' => 6,
            'is_published' => '1',
        ])->assertRedirect(route('admin.digital-education.quiz.index'));

        $question = EducationQuizQuestion::query()->where('sort_order', 6)->firstOrFail();
        $this->get(route('guest.quiz'))
            ->assertOk()
            ->assertSee('Apa yang harus diperiksa sebelum menentukan kategori limbah?')
            ->assertSee('data-correct="a"', false)
            ->assertSee('data-public-quiz-question-id="'.$question->id.'"', false);

        $this->put(route('admin.digital-education.quiz.update', $question), [
            'question' => 'Apa yang perlu diperiksa sebelum menentukan kategori limbah?',
            'option_a' => 'Sumber dan karakteristik limbah',
            'option_b' => 'Warna wadah saja',
            'option_c' => 'Nama kendaraan',
            'correct_option' => 'c',
            'explanation' => 'Identifikasi harus mengikuti ketentuan yang berlaku.',
            'sort_order' => 6,
        ])->assertRedirect(route('admin.digital-education.quiz.index'));

        $this->assertDatabaseHas('education_quiz_questions', [
            'id' => $question->id,
            'correct_option' => 'c',
            'is_published' => false,
        ]);
        $this->get(route('guest.quiz'))
            ->assertDontSee('Apa yang perlu diperiksa sebelum menentukan kategori limbah?');

        $this->delete(route('admin.digital-education.quiz.destroy', $question))
            ->assertRedirect(route('admin.digital-education.quiz.index'));
        $this->assertDatabaseMissing('education_quiz_questions', ['id' => $question->id]);
    }

    public function test_simulator_settings_can_be_updated_without_changing_its_calculation(): void
    {
        $administrator = User::factory()->create([
            'role' => Role::Admin,
            'is_active' => true,
            'is_super_admin' => true,
        ]);
        $this->actingAs($administrator, 'admin');

        $settings = TonnageSimulatorSetting::query()->findOrFail(1);
        $data = $settings->only([
            'page_heading',
            'page_description',
            'form_heading',
            'gross_label',
            'gross_help',
            'tare_label',
            'tare_help',
            'submit_label',
            'result_label',
            'result_prompt',
            'example',
            'disclaimer',
        ]);
        $data['page_heading'] = 'Simulasi tonase yang diperbarui.';
        $data['gross_label'] = 'Bruto contoh (kg)';

        $this->put(route('admin.digital-education.simulator.update'), $data)
            ->assertRedirect(route('admin.digital-education.simulator.edit'));

        $this->get(route('guest.tonnage-simulator'))
            ->assertOk()
            ->assertSee('Simulasi tonase yang diperbarui.')
            ->assertSee('Bruto contoh (kg)')
            ->assertSee('data-tonnage-simulator', false)
            ->assertSee('data-tonnage-preview="page_heading"', false)
            ->assertSee('data-tonnage-preview="disclaimer"', false)
            ->assertSee('Bruto − Tara');

        $this->assertDatabaseHas('audit_logs', [
            'event' => 'tonnage_simulator_settings.updated',
            'subject_id' => 1,
        ]);
    }

    public function test_public_video_embed_id_is_derived_only_from_supported_youtube_urls(): void
    {
        $video = new PublicContent(['youtube_url' => 'https://youtu.be/AbCdEfGh123']);
        $unsupported = new PublicContent(['youtube_url' => 'https://example.com/watch?v=AbCdEfGh123']);

        $this->assertSame('AbCdEfGh123', $video->youtubeVideoId());
        $this->assertNull($unsupported->youtubeVideoId());
    }
}
