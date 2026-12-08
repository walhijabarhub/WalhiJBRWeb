<?php

namespace Tests\Feature;

use App\Models\Content;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class ContactConfigTest extends TestCase
{
    use RefreshDatabase;

    public function test_contact_page_reflects_admin_edited_details_saved_as_wysiwyg_html(): void
    {
        // Body seperti hasil editor WYSIWYG, memakai kunci bahasa Indonesia.
        Content::create([
            'title' => 'Informasi Kontak',
            'slug' => 'kontak',
            'category' => 'kontak',
            'status' => 'published',
            'body' => '<p>alamat: Jl. Uji Coba No. 88, Bandung</p>'
                .'<p>telepon: (022) 1234567</p>'
                .'<p>wa: +62 899-0000-1111</p>'
                .'<p>email: redaksi@walhijabar.test</p>',
        ]);

        Cache::forget('global_contact');

        $response = $this->get(route('kontak'));

        $response->assertStatus(200);
        $response->assertSee('Jl. Uji Coba No. 88, Bandung');
        $response->assertSee('(022) 1234567');
        $response->assertSee('+62 899-0000-1111');
        $response->assertSee('redaksi@walhijabar.test');
    }
}
