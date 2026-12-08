<?php

namespace Tests\Feature;

use App\Enums\ContentCategory;
use App\Models\Content;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class JaringanOrganisasiTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Start from a clean network: the seed migration pre-populates members and the
     * narrative row under RefreshDatabase, so isolate tests that assert exact counts.
     */
    private function clearJaringan(): void
    {
        Content::whereIn('category', [
            ContentCategory::LembagaAnggota->value,
            ContentCategory::JaringanOrganisasi->value,
        ])->forceDelete();
    }

    public function test_about_page_lists_published_members_with_details(): void
    {
        $this->clearJaringan();

        Content::create([
            'title' => 'Pesantren At-Thariq',
            'slug' => 'lembaga-pesantren-at-thariq',
            'category' => ContentCategory::LembagaAnggota->value,
            'status' => 'published',
            'tags' => 'Kab. Garut|Jl. Pesantren No. 1|Kiai Ahmad|https://instagram.com/atthariq',
        ]);

        $response = $this->get(route('about'));

        $response->assertStatus(200);
        $response->assertSee('Pesantren At-Thariq');
        $response->assertSee('Kab. Garut');
        $response->assertSee('Jl. Pesantren No. 1');
        $response->assertSee('Kiai Ahmad');
        $response->assertSee('https://instagram.com/atthariq');
    }

    public function test_about_heading_counts_members_automatically(): void
    {
        $this->clearJaringan();

        foreach (['Lembaga A', 'Lembaga B', 'Lembaga C'] as $i => $name) {
            Content::create([
                'title' => $name,
                'slug' => 'lembaga-'.$i,
                'category' => ContentCategory::LembagaAnggota->value,
                'status' => 'published',
                'tags' => 'Kota Bandung|||',
            ]);
        }

        // A draft member must not be counted.
        Content::create([
            'title' => 'Lembaga Draf',
            'slug' => 'lembaga-draf',
            'category' => ContentCategory::LembagaAnggota->value,
            'status' => 'draft',
            'tags' => 'Kota Bandung|||',
        ]);

        // Admin-editable narrative: kabupaten count override.
        Content::create([
            'title' => 'Narasi Jaringan Organisasi',
            'slug' => 'narasi-jaringan-organisasi',
            'category' => ContentCategory::JaringanOrganisasi->value,
            'status' => 'published',
            'body' => "kabupaten: 7\nintro: Pengantar khusus jaringan.",
        ]);

        $response = $this->get(route('about'));

        $response->assertStatus(200);
        $response->assertSee('Hadir di 7 Kabupaten/Kota dengan 3 Lembaga Anggota');
        $response->assertSee('Pengantar khusus jaringan.');
        $response->assertDontSee('Lembaga Draf');
    }

    public function test_narrative_is_parsed_when_saved_as_wysiwyg_html(): void
    {
        $this->clearJaringan();

        Content::create([
            'title' => 'Lembaga Tunggal',
            'slug' => 'lembaga-tunggal',
            'category' => ContentCategory::LembagaAnggota->value,
            'status' => 'published',
            'tags' => 'Kota Bandung|||',
        ]);

        // Body seperti yang dihasilkan editor WYSIWYG (tanpa newline, memakai <p>).
        Content::create([
            'title' => 'Narasi Jaringan Organisasi',
            'slug' => 'narasi-jaringan-organisasi',
            'category' => ContentCategory::JaringanOrganisasi->value,
            'status' => 'published',
            'body' => '<p>kabupaten: 9</p><p>intro: Teks pengantar dari editor.</p>',
        ]);

        $response = $this->get(route('about'));

        $response->assertStatus(200);
        $response->assertSee('Hadir di 9 Kabupaten/Kota dengan 1 Lembaga Anggota');
        $response->assertSee('Teks pengantar dari editor.');
    }

    public function test_member_and_narrative_rows_are_excluded_from_sitemap(): void
    {
        $this->clearJaringan();

        Content::create([
            'title' => 'Lembaga Sitemap',
            'slug' => 'lembaga-sitemap-xyz',
            'category' => ContentCategory::LembagaAnggota->value,
            'status' => 'published',
            'tags' => 'Kota Bandung|||',
        ]);
        Content::create([
            'title' => 'Narasi Jaringan Organisasi',
            'slug' => 'narasi-jaringan-organisasi',
            'category' => ContentCategory::JaringanOrganisasi->value,
            'status' => 'published',
            'body' => 'kabupaten: 5',
        ]);
        // A genuine article must still be listed.
        Content::create([
            'title' => 'Artikel Sitemap',
            'slug' => 'artikel-sitemap-xyz',
            'category' => ContentCategory::Blog->value,
            'status' => 'published',
            'body' => 'Isi artikel.',
        ]);

        $response = $this->get(route('sitemap'));

        $response->assertStatus(200);
        $response->assertSee('artikel-sitemap-xyz');
        $response->assertDontSee('lembaga-sitemap-xyz');
        $response->assertDontSee('narasi-jaringan-organisasi');
    }

    public function test_admin_can_create_member_with_structured_fields(): void
    {
        $admin = User::factory()->admin()->create();

        $response = $this->actingAs($admin)->post('/admin/lembaga-anggota', [
            'title' => 'Lembaga Baru Lewat Admin',
            'status' => 'published',
            'member_kota' => 'Kab. Bogor',
            'member_alamat' => 'Jl. Contoh No. 10',
            'member_kontak' => 'Budi (0812-0000)',
            'member_website' => 'https://example.org',
        ]);

        $response->assertRedirect();

        $member = Content::where('title', 'Lembaga Baru Lewat Admin')->first();
        $this->assertNotNull($member);
        $this->assertSame(ContentCategory::LembagaAnggota->value, $member->category);
        $this->assertSame('Kab. Bogor|Jl. Contoh No. 10|Budi (0812-0000)|https://example.org', $member->tags);
    }
}
