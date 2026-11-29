<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\PublicContactMessage;
use App\Models\PublicPageSection;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PublicPageManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_create_update_publish_order_and_delete_page_sections(): void
    {
        $administrator = $this->administrator();
        $this->actingAs($administrator, 'admin');

        $this->post(route('admin.public-pages.sections.store', 'transport'), [
            'title' => 'Draft section',
            'body' => 'Belum diterbitkan.',
            'position' => 'after',
            'sort_order' => 20,
        ])->assertRedirect(route('admin.public-pages.index', 'transport'));

        $section = PublicPageSection::query()->where('title', 'Draft section')->firstOrFail();
        $this->get(route('guest.transport'))->assertOk()->assertDontSee('Draft section');

        $this->put(route('admin.public-pages.sections.update', ['transport', $section->id]), [
            'title' => 'Published safe copy',
            'body' => "<script>alert('unsafe')</script>Informasi publik.",
            'link_label' => 'Baca selengkapnya',
            'link_url' => 'https://example.test/informasi',
            'position' => 'after',
            'sort_order' => 20,
            'is_published' => '1',
        ])->assertRedirect(route('admin.public-pages.index', 'transport'));

        $this->post(route('admin.public-pages.sections.store', 'transport'), [
            'title' => 'Earlier copy',
            'body' => 'Tampil lebih awal.',
            'position' => 'after',
            'sort_order' => 5,
            'is_published' => '1',
        ])->assertRedirect(route('admin.public-pages.index', 'transport'));

        $response = $this->get(route('guest.transport'))->assertOk()->assertSee('Published safe copy')->assertSee('Earlier copy');
        $content = $response->getContent();
        $this->assertLessThan(strpos($content, 'Published safe copy'), strpos($content, 'Earlier copy'));
        $this->assertStringNotContainsString("<script>alert('unsafe')</script>", $content);
        $this->assertStringContainsString('https://example.test/informasi', $content);

        $this->assertDatabaseHas('audit_logs', [
            'event' => 'public_page_section.created',
            'subject_id' => $section->id,
            'user_id' => $administrator->id,
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'event' => 'public_page_section.updated',
            'subject_id' => $section->id,
        ]);

        $this->delete(route('admin.public-pages.sections.destroy', ['transport', $section->id]))
            ->assertRedirect(route('admin.public-pages.index', 'transport'));

        $this->assertDatabaseMissing('public_page_sections', ['id' => $section->id]);
        $this->assertDatabaseHas('audit_logs', [
            'event' => 'public_page_section.deleted',
            'subject_id' => $section->id,
        ]);
        $this->get(route('guest.transport'))->assertDontSee('Published safe copy');
    }

    public function test_new_blocks_are_listed_first_and_can_be_deactivated_and_reactivated(): void
    {
        $administrator = $this->administrator();
        $this->actingAs($administrator, 'admin');

        foreach (range(1, 16) as $number) {
            PublicPageSection::query()->create([
                'page_key' => 'home',
                'title' => 'Blok lama '.$number,
                'body' => 'Informasi lama.',
                'position' => 'after',
                'sort_order' => 0,
                'is_published' => true,
            ]);
        }

        $this->post(route('admin.public-pages.sections.store', 'home'), [
            'title' => 'Blok terbaru',
            'body' => 'Informasi terbaru.',
            'position' => 'after',
            'sort_order' => 0,
            'is_published' => '1',
        ])->assertRedirect(route('admin.public-pages.index', 'home'));

        $section = PublicPageSection::query()->where('title', 'Blok terbaru')->firstOrFail();
        $response = $this->get(route('admin.public-pages.index', 'home'))->assertOk()
            ->assertSee('Blok terbaru')
            ->assertSee('Blok lama 1')
            ->assertSee('Nonaktifkan');
        $responseContent = $response->getContent();

        $this->assertLessThan(strpos($responseContent, 'Blok lama 16'), strpos($responseContent, 'Blok terbaru'));

        $this->patch(route('admin.public-pages.sections.toggle-publication', ['home', $section->id]))
            ->assertRedirect(route('admin.public-pages.index', 'home'));

        $this->assertDatabaseHas('public_page_sections', [
            'id' => $section->id,
            'is_published' => false,
        ]);
        $this->get(route('guest.home'))->assertDontSee('Blok terbaru');
        $this->get(route('admin.public-pages.index', 'home'))
            ->assertSee('Nonaktif')
            ->assertSee('Aktifkan');

        $this->patch(route('admin.public-pages.sections.toggle-publication', ['home', $section->id]))
            ->assertRedirect(route('admin.public-pages.index', 'home'));

        $this->get(route('guest.home'))->assertSee('Blok terbaru');
        $this->assertDatabaseHas('audit_logs', [
            'event' => 'public_page_section.publication_toggled',
            'subject_id' => $section->id,
            'user_id' => $administrator->id,
        ]);
    }

    public function test_login_is_not_listed_for_page_management_and_keeps_its_authentication_form(): void
    {
        $this->actingAs($this->administrator(), 'admin')
            ->get(route('admin.public-pages.index', 'login'))
            ->assertNotFound();

        $this->get(route('guest.login'))
            ->assertOk()
            ->assertSee('name="email"', false)
            ->assertSee('name="password"', false)
            ->assertSee('action="'.route('login.store').'"', false)
            ->assertSee('method="POST"', false);
    }

    public function test_admin_editor_lists_all_managed_pages_and_validates_optional_links(): void
    {
        $this->actingAs($this->administrator(), 'admin');

        $response = $this->get(route('admin.public-pages.index', 'home'))->assertOk();

        $pages = config('public-pages');
        $managedPageKeys = array_values(array_diff(
            array_keys($pages),
            ['digitalization', 'education', 'classification', 'videos', 'management-guide', 'glossary', 'regulations', 'quiz'],
        ));
        $this->assertSame(['home', 'transport', 'recap', 'flow', 'articles', 'contact'], $managedPageKeys);

        foreach ($managedPageKeys as $pageKey) {
            $response->assertSee('Kelola '.$pages[$pageKey]['label']);
        }

        $this->get(route('admin.public-pages.index', 'contact'))->assertOk();
        $this->get(route('guest.contact'))
            ->assertOk()
            ->assertSee('AKTIF')
            ->assertSee('Kirim pesan');

        $this->post(route('guest.contact.store'), [
            'name' => 'Pengunjung',
            'email' => 'visitor@example.test',
            'subject' => 'Informasi sistem',
            'message' => 'Mohon informasi lebih lanjut.',
        ])->assertRedirect(route('guest.contact'))
            ->assertSessionHas('status');

        $contactMessage = PublicContactMessage::query()->firstOrFail();
        $this->assertSame('Pengunjung', $contactMessage->name);
        $this->assertSame('visitor@example.test', $contactMessage->email);
        $this->assertSame('Mohon informasi lebih lanjut.', $contactMessage->message);

        $this->actingAs($this->administrator(), 'admin')
            ->get(route('admin.public-pages.index', 'contact'))
            ->assertOk()
            ->assertSee('Kotak masuk Kontak')
            ->assertSee('Pengunjung')
            ->assertSee('visitor@example.test')
            ->assertSee('Mohon informasi lebih lanjut.');

        $this->from(route('admin.public-pages.sections.create', 'home'))
            ->post(route('admin.public-pages.sections.store', 'home'), [
                'title' => 'Tautan tidak lengkap',
                'body' => 'Teks isi.',
                'link_label' => 'Buka',
                'position' => 'after',
                'sort_order' => 0,
            ])
            ->assertSessionHasErrors('link_url');
    }

    public function test_contact_form_rejects_invalid_subjects_and_long_messages(): void
    {
        $this->from(route('guest.contact'))
            ->post(route('guest.contact.store'), [
                'name' => 'Pengunjung',
                'email' => 'visitor@example.test',
                'subject' => 'Topik tidak dikenal',
                'message' => str_repeat('x', 5001),
            ])
            ->assertRedirect(route('guest.contact'))
            ->assertSessionHasErrors(['subject', 'message']);

        $this->assertDatabaseCount('public_contact_messages', 0);
    }

    public function test_admin_can_update_and_reset_a_named_page_section(): void
    {
        $this->actingAs($this->administrator(), 'admin');
        $fields = config('public-pages.home.content.hero.fields');
        $content = collect($fields)->mapWithKeys(fn (array $field, string $key): array => [$key => $field['default']])->all();
        $content['headline_before'] = 'Satu perjalanan limbah,';
        $content['headline_emphasis'] = 'tercatat dengan jelas.';

        $this->post(route('admin.public-pages.content.save', ['home', 'hero']), ['content' => ['hero' => $content]])
            ->assertRedirect(route('admin.public-pages.index', 'home'));

        $this->assertDatabaseHas('public_page_sections', [
            'page_key' => 'home',
            'section_key' => 'hero',
            'is_published' => true,
        ]);
        $this->get(route('guest.home'))
            ->assertOk()
            ->assertSee('Satu perjalanan limbah,')
            ->assertSee('tercatat dengan jelas.');
        $this->assertDatabaseHas('audit_logs', [
            'event' => 'public_page_section.content_updated',
        ]);

        $this->delete(route('admin.public-pages.content.reset', ['home', 'hero']))
            ->assertRedirect(route('admin.public-pages.index', 'home'));

        $this->get(route('guest.home'))
            ->assertSee('Setiap perjalanan limbah,')
            ->assertSee('tercatat dengan baik.');
    }

    public function test_non_admin_and_cross_page_section_access_are_denied(): void
    {
        $operationalUser = User::factory()->create([
            'role' => Role::Operational,
            'is_active' => true,
        ]);

        $section = PublicPageSection::query()->create([
            'page_key' => 'home',
            'title' => 'Beranda',
            'body' => 'Isi.',
            'position' => 'after',
            'sort_order' => 0,
            'is_published' => false,
        ]);

        $this->actingAs($operationalUser, 'admin')
            ->get(route('admin.public-pages.index', 'home'))
            ->assertForbidden();

        $this->actingAs($this->administrator(), 'admin')
            ->get(route('admin.public-pages.sections.edit', ['transport', $section->id]))
            ->assertNotFound();

        $this->get(route('admin.public-pages.index', 'not-a-public-page'))
            ->assertNotFound();
    }

    private function administrator(): User
    {
        return User::factory()->create([
            'role' => Role::Admin,
            'is_active' => true,
            'is_super_admin' => true,
        ]);
    }
}
