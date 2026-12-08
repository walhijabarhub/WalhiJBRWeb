<?php

namespace App\Http\Controllers;

use App\Enums\ContentCategory;
use App\Models\Content;
use App\Services\Content\ContentCache;
use Illuminate\Http\Request;

/**
 * Handles static-ish public pages that were previously inline closures
 * in routes/web.php. Extracting them here makes the routes file clean
 * and makes each page independently testable.
 */
class PageController extends Controller
{
    public function about()
    {
        $visiMisi = Content::ofCategory(ContentCategory::VisiMisi)
            ->published()
            ->first();

        // Jaringan Organisasi — daftar lembaga anggota dikelola admin.
        // Setiap anggota disimpan sebagai satu Content; kolom tags memuat
        // "kota|alamat_kantor|kontak_ketua|website" (lihat ContentController::encodeTags).
        $members = Content::ofCategory(ContentCategory::LembagaAnggota)
            ->published()
            ->orderBy('title')
            ->get()
            ->map(function (Content $m) {
                $parts = explode('|', (string) $m->tags);

                return [
                    'name' => $m->title,
                    'city' => trim($parts[0] ?? ''),
                    'address' => trim($parts[1] ?? ''),
                    'contact' => trim($parts[2] ?? ''),
                    'website' => trim($parts[3] ?? ''),
                ];
            });

        // Jumlah lembaga dihitung otomatis dari jumlah anggota aktif.
        $lembagaCount = $members->count();

        // Narasi jaringan (jumlah kabupaten + teks pengantar) dikelola admin lewat satu
        // baris Content kategori "jaringan-organisasi" (format key: value, seperti kontak).
        $jaringanKabupaten = 13;
        $jaringanIntro = 'Anggota-anggota resmi WALHI Jawa Barat yang secara aktif mengorganisir gerakan lingkungan di tingkat lokal:';

        $config = Content::ofCategory(ContentCategory::JaringanOrganisasi)
            ->published()
            ->first();

        if ($config?->body) {
            // Body disunting lewat editor WYSIWYG, jadi bisa berisi HTML (mis. <p>..</p>).
            // Ubah tag blok menjadi baris baru agar skema "kunci: nilai" tetap terbaca.
            $normalized = preg_replace('#</(p|div|li|h[1-6])>|<br\s*/?>#i', "\n", $config->body);
            foreach (explode("\n", strip_tags(str_replace("\r", '', (string) $normalized))) as $line) {
                if (! str_contains($line, ':')) {
                    continue;
                }
                [$key, $value] = explode(':', $line, 2);
                $key = strtolower(trim($key));
                $value = trim(html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                if ($key === 'kabupaten' && ctype_digit($value) && (int) $value > 0) {
                    $jaringanKabupaten = (int) $value;
                } elseif ($key === 'intro' && $value !== '') {
                    $jaringanIntro = $value;
                }
            }
        }

        return view('tentang-kami', compact(
            'visiMisi', 'members', 'lembagaCount', 'jaringanKabupaten', 'jaringanIntro'
        ));
    }

    public function kontak()
    {
        return view('kontak');
    }

    public function pengaduan()
    {
        return view('pengaduan');
    }

    public function privacy()
    {
        return view('kebijakan-privasi');
    }

    public function transparency()
    {
        return view('transparansi-dana');
    }

    public function regulasi(Request $request)
    {
        $search = $request->input('search');
        $categoryFilter = $request->input('kategori');

        $query = Content::ofCategory(ContentCategory::Regulasi)->published();

        if ($search) {
            $query->search((string) $search);
        }

        if ($categoryFilter) {
            $tagMap = [
                'undang-undang' => 'undang-undang',
                'peraturan-pemerintah' => 'peraturan pemerintah',
                'peraturan-daerah' => 'peraturan daerah',
                'keputusan-menteri' => 'keputusan menteri',
                'peraturan-menteri' => 'peraturan menteri',
            ];
            if (isset($tagMap[$categoryFilter])) {
                $mappedTag = $tagMap[$categoryFilter];
                $query->where('tags', 'like', "%{$mappedTag}%");
            }
        }

        $items = $query->orderBy('publish_date', 'desc')->paginate(10)->withQueryString();

        [
            'total' => $totalRegulasi,
            'uu' => $countUU,
            'pp' => $countPP,
            'pd' => $countPD,
            'km' => $countKM,
        ] = ContentCache::remember(ContentCache::REGULASI_COUNTS, now()->addHour(), fn () => $this->regulasiCounts());

        return view('regulasi', compact('items', 'countUU', 'countPP', 'countPD', 'countKM', 'search', 'categoryFilter', 'totalRegulasi'));
    }

    /**
     * Published regulation counts per type, in one aggregate query.
     *
     * @return array{total: int, uu: int, pp: int, pd: int, km: int}
     */
    private function regulasiCounts(): array
    {
        $row = Content::ofCategory(ContentCategory::Regulasi)
            ->published()
            ->toBase()
            ->selectRaw('COUNT(*) AS total')
            ->selectRaw('SUM(CASE WHEN tags LIKE ? THEN 1 ELSE 0 END) AS uu', ['%undang-undang%'])
            ->selectRaw('SUM(CASE WHEN tags LIKE ? THEN 1 ELSE 0 END) AS pp', ['%peraturan pemerintah%'])
            ->selectRaw('SUM(CASE WHEN tags LIKE ? THEN 1 ELSE 0 END) AS pd', ['%peraturan daerah%'])
            ->selectRaw('SUM(CASE WHEN tags LIKE ? OR tags LIKE ? THEN 1 ELSE 0 END) AS km', ['%keputusan menteri%', '%peraturan menteri%'])
            ->first();

        return [
            'total' => (int) $row->total,
            'uu' => (int) $row->uu,
            'pp' => (int) $row->pp,
            'pd' => (int) $row->pd,
            'km' => (int) $row->km,
        ];
    }

    public function siaranPers()
    {
        $items = Content::ofCategory(ContentCategory::SiaranPers)
            ->published()
            ->orderBy('publish_date', 'desc')
            ->paginate(9)
            ->withQueryString();

        return view('siaran-pers', compact('items'));
    }

    public function infografis()
    {
        $items = Content::ofCategory(ContentCategory::Infografis)
            ->published()
            ->orderBy('publish_date', 'desc')
            ->paginate(9)
            ->withQueryString();

        return view('infografis', compact('items'));
    }

    public function laporanTahunan()
    {
        $items = Content::ofCategory(ContentCategory::LaporanTahunan)
            ->published()
            ->orderBy('publish_date', 'desc')
            ->paginate(5)
            ->withQueryString();

        return view('laporan-tahunan', compact('items'));
    }

    public function kertasPosisi()
    {
        $items = Content::ofCategory(ContentCategory::KertasPosisi)
            ->published()
            ->orderBy('publish_date', 'desc')
            ->paginate(9)
            ->withQueryString();

        return view('kertas-posisi', compact('items'));
    }

    public function catatanKritis()
    {
        $items = Content::ofCategory(ContentCategory::CatatanKritis)
            ->published()
            ->orderBy('publish_date', 'desc')
            ->paginate(9)
            ->withQueryString();

        return view('catatan-kritis', compact('items'));
    }

    public function donasi()
    {
        return view('donasi');
    }

    public function sitemap()
    {
        // Only editorial content gets a public detail page; profile/config/beranda
        // categories (kontak, banner, lembaga-anggota, jaringan-organisasi, …) are
        // rendered inline on other pages and must not appear in the sitemap.
        $contents = ContentCache::remember(ContentCache::SITEMAP, now()->addHour(), fn () => Content::select('slug', 'updated_at')
            ->publishable()
            ->published()
            ->orderBy('updated_at', 'desc')
            ->get());

        return response()
            ->view('sitemap', compact('contents'))
            ->header('Content-Type', 'text/xml');
    }

    public function robots()
    {
        $path = public_path('robots.txt');

        if (file_exists($path)) {
            $content = file_get_contents($path);
            $content = str_replace('Sitemap: /sitemap.xml', 'Sitemap: '.url('sitemap.xml'), $content);
        } else {
            $sitemapUrl = url('sitemap.xml');
            $content = "User-agent: *\nAllow: /\nDisallow: /admin/\nDisallow: /login\nDisallow: /register\nDisallow: /profile\n\nSitemap: {$sitemapUrl}\n";
        }

        return response($content, 200)->header('Content-Type', 'text/plain');
    }
}
