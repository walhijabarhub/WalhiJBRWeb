<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    /**
     * Daftar lembaga anggota awal (sebelumnya di-hardcode di tentang-kami.blade.php).
     * "Pesantren At-Thariq" adalah anggota baru (29 → 30 lembaga).
     *
     * @var array<int, array{name: string, city: string}>
     */
    private array $members = [
        ['name' => 'YPBB', 'city' => 'Kota Bandung'],
        ['name' => 'Argawilis ISBI', 'city' => 'Kota Bandung'],
        ['name' => 'FK3I Jawa Barat', 'city' => 'Kota Bandung'],
        ['name' => 'Mapenta Unisba', 'city' => 'Kota Bandung'],
        ['name' => 'HMTL Unpas', 'city' => 'Kota Bandung'],
        ['name' => 'Pakuan', 'city' => 'Kota Bandung'],
        ['name' => 'Poklan', 'city' => 'Kota Bandung'],
        ['name' => 'LPTT', 'city' => 'Kota Bandung'],
        ['name' => 'Katurnagari', 'city' => 'Kota Bandung'],
        ['name' => 'PPMK-SA', 'city' => 'Kota Bandung'],
        ['name' => 'Swadaya Muda', 'city' => 'Kota Bandung'],
        ['name' => 'LKrapin', 'city' => 'Kota Bandung'],
        ['name' => 'PSDK', 'city' => 'Kab. Bandung'],
        ['name' => 'Lencana', 'city' => 'Kab. Bandung'],
        ['name' => 'MPSA', 'city' => 'Kab. Bandung'],
        ['name' => 'Siklus', 'city' => 'Kab. Indramayu'],
        ['name' => 'Paguyuban Bale Rahayat', 'city' => 'Kab. Banjar'],
        ['name' => 'Rekapala', 'city' => 'Kab. Garut'],
        ['name' => 'SPP', 'city' => 'Kab. Garut'],
        ['name' => 'FPPMG', 'city' => 'Kab. Garut'],
        ['name' => 'UKL Fapet Unpad', 'city' => 'Kab. Sumedang'],
        ['name' => 'Himikan Unpad', 'city' => 'Kab. Sumedang'],
        ['name' => 'Palamus', 'city' => 'Kab. Subang'],
        ['name' => 'Forum Akar', 'city' => 'Kab. Banjar'],
        ['name' => 'FMPL', 'city' => 'Kab. Bogor'],
        ['name' => 'Farmaci', 'city' => 'Kab. Ciamis'],
        ['name' => 'Mahakupala', 'city' => 'Kab. Kuningan'],
        ['name' => 'Blue Ocean', 'city' => 'Kab. Cirebon'],
        ['name' => 'FMPR', 'city' => 'Kab. Tasikmalaya'],
        ['name' => 'Pesantren At-Thariq', 'city' => 'Kab. Garut'],
    ];

    public function up(): void
    {
        // Field anggota (kota|alamat|kontak|website) disimpan di kolom tags.
        // Lebarkan ke TEXT agar alamat/website panjang tidak melebihi VARCHAR(255).
        Schema::table('contents', function (Blueprint $table) {
            $table->text('tags')->nullable()->change();
        });

        $now = now();

        // Seed daftar anggota hanya jika belum ada (idempotent & aman untuk production).
        if (DB::table('contents')->where('category', 'lembaga-anggota')->doesntExist()) {
            $existingSlugs = DB::table('contents')->pluck('slug')->all();
            $taken = array_flip($existingSlugs);
            $rows = [];

            foreach ($this->members as $member) {
                $base = 'lembaga-'.Str::slug($member['name']);
                $slug = $base;
                $i = 2;
                while (isset($taken[$slug])) {
                    $slug = $base.'-'.$i++;
                }
                $taken[$slug] = true;

                $rows[] = [
                    'title' => $member['name'],
                    'slug' => $slug,
                    'body' => null,
                    // tags: kota|alamat|kontak|website — hanya kota yang terisi di awal.
                    'tags' => $member['city'].'|||',
                    'status' => 'published',
                    'category' => 'lembaga-anggota',
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }

            DB::table('contents')->insert($rows);
        }

        // Seed baris konfigurasi narasi jaringan (jumlah kabupaten + teks pengantar).
        if (DB::table('contents')->where('category', 'jaringan-organisasi')->doesntExist()) {
            DB::table('contents')->insert([
                'title' => 'Narasi Jaringan Organisasi',
                'slug' => 'narasi-jaringan-organisasi',
                'body' => "kabupaten: 13\nintro: Anggota-anggota resmi WALHI Jawa Barat yang secara aktif mengorganisir gerakan lingkungan di tingkat lokal:",
                'tags' => null,
                'status' => 'published',
                'category' => 'jaringan-organisasi',
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        DB::table('contents')->whereIn('category', ['lembaga-anggota', 'jaringan-organisasi'])->delete();

        Schema::table('contents', function (Blueprint $table) {
            $table->string('tags')->nullable()->change();
        });
    }
};
