<?php

namespace Tests\Feature;

use App\Models\Content;
use App\Services\Content\ShareImage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Link previews (WhatsApp, Facebook, X, Telegram): one absolute image with its real
 * size, and a readable description.
 */
class SocialSharePreviewTest extends TestCase
{
    use RefreshDatabase;

    private function article(array $attributes = []): Content
    {
        return Content::create($attributes + [
            'title' => 'Artikel Pratinjau',
            'slug' => 'artikel-pratinjau',
            'category' => 'blog',
            'status' => 'published',
            'publish_date' => now()->subDay(),
            'body' => '<p>Isi artikel.</p>',
        ]);
    }

    /** @return list<string> every value of a meta tag, decoded */
    private function meta(string $html, string $key): array
    {
        preg_match_all('#<meta (?:property|name)="'.preg_quote($key, '#').'" content="([^"]*)"#', $html, $m);

        return array_map(fn ($v) => html_entity_decode($v, ENT_QUOTES | ENT_HTML5), $m[1]);
    }

    private function page(string $url): string
    {
        return $this->get($url)->assertOk()->getContent();
    }

    private function jsonLd(string $html): array
    {
        $this->assertSame(1, preg_match('#<script type="application/ld\+json">(.*?)</script>#s', $html, $m));

        return json_decode($m[1], true, flags: JSON_THROW_ON_ERROR);
    }

    public static function publicPages(): array
    {
        return [['home'], ['about'], ['blog'], ['kontak'], ['regulasi'], ['kertas-posisi']];
    }

    #[DataProvider('publicPages')]
    public function test_public_pages_share_the_absolute_default_card(string $route): void
    {
        $html = $this->page(route($route));
        $card = asset(ShareImage::DEFAULT_PATH);

        $this->assertStringStartsWith('http', $card);
        $this->assertSame([$card], $this->meta($html, 'og:image'));
        $this->assertSame(['1200'], $this->meta($html, 'og:image:width'));
        $this->assertSame(['630'], $this->meta($html, 'og:image:height'));
        $this->assertSame([$card], array_values(array_unique($this->meta($html, 'twitter:image'))));
        $this->assertSame($card, $this->jsonLd($html)['image']);
    }

    public function test_default_card_is_a_small_1200x630_image(): void
    {
        $file = public_path(ShareImage::DEFAULT_PATH);

        $this->assertSame([1200, 630], array_slice(getimagesize($file), 0, 2));
        $this->assertLessThan(300 * 1024, filesize($file));
    }

    public function test_article_shares_its_own_image_once_with_the_real_size(): void
    {
        Storage::fake('public');
        $path = UploadedFile::fake()->image('foto.jpg', 800, 500)->store('uploads', 'public');
        $html = $this->page(route('content.show', $this->article(['image_url' => $path])->slug));

        $this->assertSame([asset('storage/'.$path)], $this->meta($html, 'og:image'));
        $this->assertSame(['800'], $this->meta($html, 'og:image:width'));
        $this->assertSame(['500'], $this->meta($html, 'og:image:height'));
        $this->assertSame(asset('storage/'.$path), $this->jsonLd($html)['image']);
    }

    public function test_external_image_is_used_without_a_guessed_size(): void
    {
        $html = $this->page(route('content.show', $this->article(['image_url' => 'https://example.org/a.jpg'])->slug));

        $this->assertSame(['https://example.org/a.jpg'], $this->meta($html, 'og:image'));
        $this->assertSame([], $this->meta($html, 'og:image:width'));
    }

    public static function unusableImages(): array
    {
        return [
            'none' => [null],
            'missing file' => ['uploads/hilang.jpg'],
            'document' => ['documents/laporan.pdf'],
            'path traversal' => ['/storage/../../.env'],
        ];
    }

    #[DataProvider('unusableImages')]
    public function test_article_without_a_usable_image_shares_the_default_card(?string $imageUrl): void
    {
        Storage::fake('public');
        $html = $this->page(route('content.show', $this->article(['image_url' => $imageUrl])->slug));

        $this->assertSame([asset(ShareImage::DEFAULT_PATH)], $this->meta($html, 'og:image'));
    }

    public function test_annual_report_description_is_not_raw_json(): void
    {
        $report = $this->article([
            'category' => 'laporan-tahunan',
            'body' => json_encode(['subtitle' => 'Tahun Perjuangan', 'stats' => ['241 Kasus'], 'pages' => '10 Halaman']),
        ]);

        $this->assertSame(['Tahun Perjuangan'], $this->meta($this->page(route('content.show', $report->slug)), 'og:description'));
    }

    public function test_description_is_clean_text(): void
    {
        $html = $this->page(route('content.show', $this->article([
            'body' => "<p>Hutan&nbsp;&amp; air</p><p>Target <strong>&lt;50%</strong>\n di 2030</p>",
        ])->slug));

        $this->assertSame(['Hutan & air Target <50% di 2030'], $this->meta($html, 'og:description'));
    }

    public function test_article_without_text_uses_the_site_description(): void
    {
        $html = $this->page(route('content.show', $this->article(['body' => '<p><br></p>'])->slug));

        $this->assertSame([config('seotools.meta.defaults.description')], $this->meta($html, 'og:description'));
    }

    public function test_encoded_markup_in_a_body_cannot_leave_the_json_ld_script(): void
    {
        $html = $this->page(route('content.show', $this->article([
            'body' => '<p>&lt;/script&gt;&lt;img src=x id=lolos&gt;</p>',
        ])->slug));

        $this->assertStringNotContainsString('</script><img src=x id=lolos>', $html);
        $this->assertStringContainsString('id=lolos', $this->jsonLd($html)['description']);
    }

    public function test_homepage_statistic_keeps_a_less_than_sign_and_drops_tags(): void
    {
        $this->article(['title' => 'Target Emisi', 'slug' => 'target-emisi', 'category' => 'statistik', 'body' => 'target <50% di 2030']);
        $this->article(['title' => 'Kasus', 'slug' => 'kasus', 'category' => 'statistik', 'body' => '<p>2.800+</p>']);

        $this->get(route('home'))->assertOk()
            ->assertSee('>target &lt;50% di 2030</div>', false)
            ->assertSee('>2.800+</div>', false);
    }
}
