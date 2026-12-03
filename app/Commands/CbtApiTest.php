<?php

namespace App\Commands;

use App\Models\AnswerModel;
use App\Models\AttemptModel;
use App\Models\ExamModel;
use App\Models\QuestionModel;
use App\Models\StudentModel;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;

/**
 * Uji end-to-end API v1 + esai lewat HTTP nyata terhadap `php spark serve`.
 * Membuat fixture sendiri (bank campuran 3 PG + 2 esai, 2 siswa, 2 ujian),
 * menjalankan alur API penuh, penilaian esai admin, lalu menghapus fixture.
 *
 * php spark cbt:apitest [--url http://localhost:8086]
 */
class CbtApiTest extends BaseCommand
{
    protected $group       = 'CBT';
    protected $name        = 'cbt:apitest';
    protected $description = 'Smoke test API v1 + esai: auth token, mulai, jawab batch, selesai, penilaian admin, sinkronisasi offline (deadline mundur).';
    protected $usage       = 'cbt:apitest [--url http://localhost:8086]';
    protected $options     = ['--url' => 'Base URL server yang sedang berjalan'];

    private string $base;
    private int $pass = 0;
    private int $fail = 0;
    private ?string $token = null;
    private ?string $token2 = null;
    private string $jarWeb;
    private string $jarAdmin;

    public function run(array $params)
    {
        helper('cbt');
        $this->base     = rtrim((string) (CLI::getOption('url') ?: 'http://localhost:8086'), '/');
        $tmp            = sys_get_temp_dir();
        $this->jarWeb   = tempnam($tmp, 'cbtAW');
        $this->jarAdmin = tempnam($tmp, 'cbtAA');

        CLI::write("Target: {$this->base}", 'yellow');
        CLI::newLine();

        $db  = db_connect();
        $ids = ['bank' => null, 'soal' => ['pg' => [], 'esai' => []], 'exam' => null, 'examSelfie' => null, 'siswa' => null, 'siswa2' => null, 'admin' => null];

        try {
            // ---------------------------------------------------------- fixture
            $bankModel = model(\App\Models\BankModel::class);
            $ids['bank'] = (int) $bankModel->insert([
                'nama'  => '__APIBANK__',
                'mapel' => 'Uji API',
            ], true);

            $qModel = model(QuestionModel::class);
            // 3 PG bobot 1 (kunci A, B, C)
            foreach (['A', 'B', 'C'] as $n => $k) {
                $ids['soal']['pg'][] = (int) $qModel->insert([
                    'bank_id' => $ids['bank'],
                    'teks'    => 'PG uji ' . ($n + 1),
                    'opsi_a'  => 'pilihan A',
                    'opsi_b'  => 'pilihan B',
                    'opsi_c'  => 'pilihan C',
                    'opsi_d'  => 'pilihan D',
                    'opsi_e'  => 'pilihan E',
                    'kunci'   => $k,
                    'bobot'   => 1,
                ], true);
            }
            // 2 esai bobot 2
            foreach ([1, 2] as $n) {
                $ids['soal']['esai'][] = (int) $qModel->insert([
                    'bank_id' => $ids['bank'],
                    'tipe'    => 'esai',
                    'teks'    => 'Esai uji ' . $n . ': jelaskan dengan kata-katamu.',
                    'kunci'   => null,
                    'bobot'   => 2,
                ], true);
            }

            $examModel = model(ExamModel::class);
            $ids['exam'] = (int) $examModel->insert([
                'nama'            => '__API UJIAN__',
                'bank_id'         => $ids['bank'],
                'kelas'           => '__APIKLS__',
                'jumlah_soal'     => 0,
                'durasi_menit'    => 60,
                'mulai_at'        => date('Y-m-d H:i:s', strtotime('-10 minutes')),
                'selesai_at'      => date('Y-m-d H:i:s', strtotime('+2 hours')),
                'acak_soal'       => 0,
                'acak_opsi'       => 0,
                'tampilkan_hasil' => 1,
                'aktif'           => 1,
            ], true);
            $ids['examSelfie'] = (int) $examModel->insert([
                'nama'            => '__API UJIAN SELFIE__',
                'bank_id'         => $ids['bank'],
                'kelas'           => '__APIKLS__',
                'jumlah_soal'     => 0,
                'durasi_menit'    => 60,
                'mulai_at'        => date('Y-m-d H:i:s', strtotime('-10 minutes')),
                'selesai_at'      => date('Y-m-d H:i:s', strtotime('+2 hours')),
                'acak_soal'       => 0,
                'acak_opsi'       => 0,
                'tampilkan_hasil' => 1,
                'absen_selfie'    => 1,
                'aktif'           => 1,
            ], true);

            $tok1 = StudentModel::generateToken();
            $tok2 = StudentModel::generateToken();
            $ids['siswa'] = (int) model(StudentModel::class)->insert([
                'nis' => '__API001__', 'nama' => 'Siswa API Satu', 'kelas' => '__APIKLS__',
                'jk' => 'L', 'token' => $tok1, 'aktif' => 1,
            ], true);
            $ids['siswa2'] = (int) model(StudentModel::class)->insert([
                'nis' => '__API002__', 'nama' => 'Siswa API Dua', 'kelas' => '__APIKLS__',
                'jk' => 'L', 'token' => $tok2, 'aktif' => 1,
            ], true);

            // admin khusus uji (password bcrypt 'apitest123')
            // Catatan: BaseBuilder::insert() mengembalikan bool, BUKAN id —
            // ambil id lewat insertID().
            $db->table('admins')->insert([
                'nama' => 'Admin API Uji', 'username' => '__apiadmin__',
                'password_hash' => password_hash('apitest123', PASSWORD_DEFAULT), 'aktif' => 1,
            ]);
            $ids['admin'] = (int) $db->insertID();

            CLI::write('Fixture dibuat: bank campuran 3 PG + 2 esai, 2 ujian, 2 siswa, 1 admin.', 'cyan');
            CLI::newLine();

            // ------------------------------------------------------- A. auth
            CLI::write('A. Auth token API', 'yellow');
            $r = $this->api('GET', 'api/v1/ujian');
            $this->ok($r['code'] === 401, "Tanpa token -> 401 (dapat {$r['code']})");
            $r = $this->api('GET', 'api/v1/ujian', null, 'Bearer salah');
            $this->ok($r['code'] === 401, "Token ngawur -> 401 (dapat {$r['code']})");
            $r = $this->apiJson('POST', 'api/v1/auth/login', ['nis' => '__API001__', 'token' => 'SALAH1']);
            $this->ok($r['code'] === 401, "Login token salah -> 401 (dapat {$r['code']})");
            $r = $this->apiJson('POST', 'api/v1/auth/login', ['nis' => '__API001__', 'token' => $tok1]);
            $this->ok($r['code'] === 200 && ! empty($r['json']['token']), 'Login benar -> 200 + token');
            $this->token = $r['json']['token'] ?? null;
            $this->ok(($r['json']['siswa']['nama'] ?? '') === 'Siswa API Satu', 'Login mengembalikan data siswa');
            $this->ok(! isset($r['json']['siswa']['token']), 'Token kartu TIDAK bocor di respons login');
            $r = $this->apiJson('POST', 'api/v1/auth/login', ['nis' => '__API002__', 'token' => $tok2]);
            $this->token2 = $r['json']['token'] ?? null;
            $this->ok($this->token2 !== null && $this->token2 !== $this->token, 'Siswa kedua dapat token berbeda');

            // ------------------------------------------------------- B. daftar
            CLI::newLine();
            CLI::write('B. Daftar & detail ujian', 'yellow');
            $r = $this->api('GET', 'api/v1/ujian', $this->token);
            $this->ok($r['code'] === 200, "GET /api/v1/ujian 200 (dapat {$r['code']})");
            $this->ok(str_contains($r['body'], '__API UJIAN__'), 'Ujian aktif muncul di daftar API');
            $r = $this->api('GET', 'api/v1/ujian/' . $ids['exam'], $this->token);
            $this->ok($r['code'] === 200, "GET detail 200 (dapat {$r['code']})");
            $this->ok(($r['json']['ujian']['jumlah_soal'] ?? 0) === 5, 'Detail: jumlah_soal = 5 (dapat ' . ($r['json']['ujian']['jumlah_soal'] ?? '?') . ')');
            $this->ok(($r['json']['ujian']['butuh_token'] ?? null) === false, 'Detail: butuh_token = false');
            $r = $this->api('GET', 'api/v1/ujian/999999', $this->token);
            $this->ok($r['code'] === 404, "Ujian tidak ada -> 404 (dapat {$r['code']})");

            // ------------------------------------------------------- C. mulai
            CLI::newLine();
            CLI::write('C. Mulai ujian via API', 'yellow');
            $r = $this->apiJson('POST', 'api/v1/ujian/' . $ids['exam'] . '/mulai', []);
            $this->ok($r['code'] === 200, "POST mulai 200 (dapat {$r['code']})");
            $this->ok(count($r['json']['soal'] ?? []) === 5, 'Mulai mengembalikan 5 soal');
            $this->ok(! str_contains($r['body'], '"kunci"'), 'Payload soal TIDAK mengandung kunci jawaban');
            $tipe = array_column($r['json']['soal'] ?? [], 'tipe');
            $this->ok(count(array_filter($tipe, static fn ($t) => $t === 'esai')) === 2, 'Payload memuat 2 soal esai');
            $this->ok(count(array_filter($r['json']['soal'] ?? [], static fn ($s) => isset($s['opsi']))) === 3, 'Hanya soal PG yang punya opsi');
            $attempt = model(AttemptModel::class)->findAktif($ids['exam'], $ids['siswa']);
            $this->ok($attempt !== null && $attempt['status'] === 'berlangsung', 'Attempt dibuat via API');

            // soal endpoint mengembalikan jawaban tersimpan (masih kosong)
            $r = $this->api('GET', 'api/v1/ujian/' . $ids['exam'] . '/soal', $this->token);
            $this->ok($r['code'] === 200 && count($r['json']['soal'] ?? []) === 5, 'GET soal 200 + 5 soal');

            // ------------------------------------------------------- D. jawab
            CLI::newLine();
            CLI::write('D. Jawab PG + esai (tunggal & batch)', 'yellow');
            [$pg1, $pg2, $pg3] = $ids['soal']['pg'];
            [$es1, $es2] = $ids['soal']['esai'];

            $r = $this->apiJson('POST', 'api/v1/ujian/' . $ids['exam'] . '/jawab', ['question_id' => $pg1, 'jawaban' => 'A']);
            $this->ok($r['code'] === 200 && ($r['json']['disimpan'] ?? 0) === 1, 'Jawab PG tunggal benar -> disimpan');
            $r = $this->apiJson('POST', 'api/v1/ujian/' . $ids['exam'] . '/jawab', ['question_id' => $pg2, 'jawaban' => 'A']);
            $this->ok($r['code'] === 200, 'Jawab PG tunggal salah -> disimpan');
            $r = $this->apiJson('POST', 'api/v1/ujian/' . $ids['exam'] . '/jawab', [
                'jawaban' => [
                    ['question_id' => $pg3, 'jawaban' => ''],           // PG dikosongkan
                    ['question_id' => $es1, 'jawaban' => 'Jawaban esai pertama, cukup panjang.'],
                    ['question_id' => $es2, 'jawaban' => 'Jawaban esai kedua.'],
                ],
            ]);
            $this->ok($r['code'] === 200 && ($r['json']['disimpan'] ?? 0) === 3, 'Jawab batch 3 butir -> disimpan semua');
            $this->ok(($r['json']['sinkronisasi_telat'] ?? null) === false, 'Jawaban sebelum deadline: sinkronisasi_telat = false');

            $peta = model(AnswerModel::class)->petaAttempt((int) $attempt['id']);
            $this->ok(count($peta) === 5, 'Tepat 5 jawaban tersimpan di DB (dapat ' . count($peta) . ')');
            $this->ok(($peta[$es1]['jawaban_teks'] ?? '') === 'Jawaban esai pertama, cukup panjang.', 'Teks esai tersimpan di jawaban_teks');
            $this->ok(array_key_exists('jawaban', $peta[$es1]) && $peta[$es1]['jawaban'] === null, 'Kolom jawaban CHAR tetap NULL untuk esai');
            $this->ok(array_key_exists('benar', $peta[$pg1]) && $peta[$pg1]['benar'] === null, 'Flag benar PG belum ditulis sebelum finalisasi');

            // validasi: opsi ngawur & esai > 5000 karakter ditolak
            $r = $this->apiJson('POST', 'api/v1/ujian/' . $ids['exam'] . '/jawab', ['question_id' => $pg1, 'jawaban' => 'Z']);
            $this->ok($r['code'] === 200 && count($r['json']['ditolak'] ?? []) === 1, 'Pilihan Z masuk daftar ditolak');
            $r = $this->apiJson('POST', 'api/v1/ujian/' . $ids['exam'] . '/jawab', ['question_id' => $es1, 'jawaban' => str_repeat('x', 5001)]);
            $this->ok(count($r['json']['ditolak'] ?? []) === 1, 'Esai > 5000 karakter ditolak');
            $this->ok(
                model(AnswerModel::class)->petaAttempt((int) $attempt['id'])[$es1]['jawaban_teks'] === 'Jawaban esai pertama, cukup panjang.',
                'Esai kepanjangan tidak menimpa jawaban lama'
            );
            $r = $this->apiJson('POST', 'api/v1/ujian/' . $ids['exam'] . '/jawab', ['question_id' => 999999, 'jawaban' => 'A']);
            $this->ok(count($r['json']['ditolak'] ?? []) === 1, 'Soal bukan milik attempt ditolak');

            // ------------------------------------------------------- E. selesai
            CLI::newLine();
            CLI::write('E. Selesai & hasil (skor tertunda)', 'yellow');
            $r = $this->apiJson('POST', 'api/v1/ujian/' . $ids['exam'] . '/selesai', []);
            $this->ok($r['code'] === 200, "POST selesai 200 (dapat {$r['code']})");
            $h = $r['json']['hasil'] ?? [];
            $this->ok(array_key_exists('skor', $h) && $h['skor'] === null, 'Skor NULL karena ada esai belum dinilai');
            $this->ok(($h['perlu_penilaian'] ?? false) === true, 'perlu_penilaian = true');
            $this->ok((int) ($h['benar'] ?? -1) === 1, 'Benar PG = 1 (dapat ' . ($h['benar'] ?? '?') . ')');
            $this->ok((int) ($h['salah'] ?? -1) === 1, 'Salah PG = 1');
            $this->ok((int) ($h['kosong'] ?? -1) === 1, 'Kosong PG = 1 (esai tidak dihitung)');

            $sesudah = model(AttemptModel::class)->find((int) $attempt['id']);
            $this->ok($sesudah['status'] === 'selesai', 'Status attempt = selesai');
            $this->ok($sesudah['skor'] === null, 'Skor NULL di DB');
            $flag = model(AnswerModel::class)->petaAttempt((int) $attempt['id']);
            $this->ok((int) ($flag[$pg1]['benar'] ?? -1) === 1, 'Flag benar=1 pada PG yang tepat');
            $this->ok((int) ($flag[$pg2]['benar'] ?? -1) === 0, 'Flag benar=0 pada PG yang salah');

            $r = $this->api('GET', 'api/v1/ujian/' . $ids['exam'] . '/hasil', $this->token);
            $this->ok($r['code'] === 200 && ($r['json']['hasil']['menunggu_penilaian'] ?? false) === true, 'GET hasil: menunggu_penilaian = true');
            $r = $this->apiJson('POST', 'api/v1/ujian/' . $ids['exam'] . '/jawab', ['question_id' => $pg1, 'jawaban' => 'B']);
            $this->ok($r['code'] === 409, "Jawab setelah selesai -> 409 (dapat {$r['code']})");

            // ------------------------------------------------------- F. nilai esai
            CLI::newLine();
            CLI::write('F. Penilaian esai admin', 'yellow');
            $this->loginAdmin();
            $g = $this->getWeb('admin/ujian/nilai-esai/' . $ids['exam'] . '/' . $ids['siswa'], $this->jarAdmin);
            $this->ok($g['code'] === 200 && str_contains($g['body'], 'Penilaian Esai'), 'Halaman nilai esai 200');
            $this->ok(str_contains($g['body'], 'Jawaban esai pertama'), 'Teks esai siswa tampil di halaman penilaian');

            // nilai esai 1 = 2 (penuh), esai 2 = 1 (setengah) -> skor (1 + 3) / 7 * 100 = 57.14
            $c = $this->csrfFor('admin/ujian/nilai-esai/' . $ids['exam'] . '/' . $ids['siswa'], $this->jarAdmin);
            $r = $this->postWeb('admin/ujian/nilai-esai/' . $ids['exam'] . '/' . $ids['siswa'], [
                'nilai' => [$es1 => '2', $es2 => '1'],
                ($c[0] ?? 'csrf_test_name') => ($c[1] ?? ''),
            ], $this->jarAdmin);
            $this->ok(in_array($r['code'], [302, 303], true), "Simpan nilai esai -> redirect ({$r['code']})");

            $akhir = model(AttemptModel::class)->find((int) $attempt['id']);
            $this->ok(abs((float) $akhir['skor'] - 57.14) < 0.01, 'Skor akhir = 57.14 (dapat ' . $akhir['skor'] . ')');
            $this->ok((int) ($akhir['perlu_penilaian'] ?? 1) === 0, 'perlu_penilaian = 0 setelah semua esai dinilai');

            $r = $this->api('GET', 'api/v1/ujian/' . $ids['exam'] . '/hasil', $this->token);
            $this->ok(abs((float) ($r['json']['hasil']['skor'] ?? 0) - 57.14) < 0.01, 'GET hasil API menampilkan 57.14');
            $g = $this->getWeb('admin/ujian/jawaban/' . $ids['exam'] . '/' . $ids['siswa'], $this->jarAdmin);
            $this->ok(str_contains($g['body'], '57,14'), 'Nilai 57,14 tampil di detail jawaban admin');
            $this->ok(str_contains($g['body'], 'Nilai 2 / 2') || str_contains($g['body'], 'Nilai 2'), 'Nilai esai tampil di detail jawaban');

            // ------------------------------------------------------- G. anti-cheat
            CLI::newLine();
            CLI::write('G. Anti-cheat: PG direset, esai dipertahankan', 'yellow');
            $r = $this->apiJson('POST', 'api/v1/ujian/' . $ids['examSelfie'] . '/mulai', [], $this->token2);
            $this->ok($r['code'] === 403 && ($r['json']['butuh_selfie'] ?? false) === true, 'Mulai ujian selfie tanpa selfie -> 403 butuh_selfie');
            // ujian biasa untuk siswa 2
            $r = $this->apiJson('POST', 'api/v1/ujian/' . $ids['exam'] . '/mulai', [], $this->token2);
            $this->ok($r['code'] === 200, 'Siswa 2 mulai ujian biasa');
            $att2 = model(AttemptModel::class)->findAktif($ids['exam'], $ids['siswa2']);
            $this->apiJson('POST', 'api/v1/ujian/' . $ids['exam'] . '/jawab', [
                'jawaban' => [
                    ['question_id' => $pg1, 'jawaban' => 'A'],
                    ['question_id' => $es1, 'jawaban' => 'Esai yang harus selamat dari pelanggaran.'],
                ],
            ], $this->token2);
            $hasil = model(AttemptModel::class)->catatPelanggaran((int) $att2['id']);
            $this->ok($hasil !== null && $hasil['pelanggaran'] === 1, 'Pelanggaran pertama tercatat');
            $sisa = model(AnswerModel::class)->petaAttempt((int) $att2['id']);
            $this->ok(! isset($sisa[$pg1]), 'Jawaban PG terhapus setelah pelanggaran');
            $this->ok(($sisa[$es1]['jawaban_teks'] ?? '') === 'Esai yang harus selamat dari pelanggaran.', 'Jawaban esai DIPERTAHANKAN setelah pelanggaran');

            // ------------------------------------------------------- H. selfie API
            CLI::newLine();
            CLI::write('H. Selfie via API', 'yellow');
            $foto = $this->buatJpegDummy();
            $r = $this->uploadSelfie($ids['examSelfie'], $foto, $this->token2);
            $this->ok($r['code'] === 200 && ($r['json']['ok'] ?? false) === true, "Upload selfie API 200 (dapat {$r['code']})");
            $ada = model(\App\Models\SelfieModel::class)->untukSiswa($ids['examSelfie'], $ids['siswa2']);
            $this->ok($ada !== null, 'Selfie tersimpan di DB');
            $r = $this->apiJson('POST', 'api/v1/ujian/' . $ids['examSelfie'] . '/mulai', [], $this->token2);
            $this->ok($r['code'] === 200, 'Mulai ujian selfie setelah selfie berhasil');
            @unlink($foto);

            // ------------------------------------------------------- I. sinkronisasi offline (OPSI 3)
            CLI::newLine();
            CLI::write('I. Sinkronisasi offline — deadline mundur (OPSI 3)', 'yellow');
            $att2 = model(AttemptModel::class)->findAktif($ids['exam'], $ids['siswa2']);
            // jaring pengaman: tanpa offline_seconds, jawaban telat tetap diterima + ditandai
            model(AttemptModel::class)->update((int) $att2['id'], ['deadline_at' => date('Y-m-d H:i:s', time() - 60)]);
            $r = $this->apiJson('POST', 'api/v1/ujian/' . $ids['exam'] . '/jawab', ['question_id' => $pg2, 'jawaban' => 'B'], $this->token2);
            $this->ok($r['code'] === 200 && ($r['json']['sinkronisasi_telat'] ?? false) === true, 'Jawaban setelah deadline tetap diterima + ditandai sinkronisasi_telat');
            $peta2 = model(AnswerModel::class)->petaAttempt((int) $att2['id']);
            $this->ok(($peta2[$pg2]['jawaban'] ?? '') === 'B', 'Jawaban telat tersimpan di DB');
            // OPSI 3: dengan offline_seconds, deadline mundur & jawaban dihitung tepat waktu
            model(AttemptModel::class)->update((int) $att2['id'], ['deadline_at' => date('Y-m-d H:i:s', time() - 60)]);
            $deadlineLama = (string) model(AttemptModel::class)->find((int) $att2['id'])['deadline_at'];
            $r = $this->apiJson('POST', 'api/v1/ujian/' . $ids['exam'] . '/jawab', ['question_id' => $pg3, 'jawaban' => 'C', 'offline_seconds' => 3600], $this->token2);
            $this->ok($r['code'] === 200 && ($r['json']['sinkronisasi_telat'] ?? true) === false, 'Jawaban + offline_seconds 3600 -> sinkronisasi_telat = false');
            $this->ok(($r['json']['deadline_mundur_detik'] ?? 0) === 3600, 'Respons melaporkan deadline_mundur_detik = 3600');
            $att2c = model(AttemptModel::class)->find((int) $att2['id']);
            $this->ok(strtotime((string) $att2c['deadline_at']) - strtotime($deadlineLama) === 3600, 'deadline_at di DB mundur tepat 3600 detik');
            $peta2 = model(AnswerModel::class)->petaAttempt((int) $att2['id']);
            $this->ok(($peta2[$pg3]['jawaban'] ?? '') === 'C', 'Jawaban sinkronisasi tersimpan di DB');
            $r = $this->apiJson('POST', 'api/v1/ujian/' . $ids['exam'] . '/jawab', ['question_id' => $pg3, 'jawaban' => 'C', 'offline_seconds' => 90000], $this->token2);
            $this->ok($r['code'] === 422, 'offline_seconds > 86400 -> 422');
            $att2b = model(AttemptModel::class)->find((int) $att2['id']);
            $this->ok($att2b['status'] === 'berlangsung', 'Attempt TIDAK auto-finalisasi oleh endpoint jawab');

            // ------------------------------------------------------- I-b. pause-timer API
            CLI::newLine();
            CLI::write('I-b. Pause-timer API (mekanisme deadline mundur)', 'yellow');
            $dlSebelum = (string) model(AttemptModel::class)->find((int) $att2['id'])['deadline_at'];
            $r = $this->apiJson('POST', 'api/v1/ujian/' . $ids['exam'] . '/pause-timer', ['pause_seconds' => 600], $this->token2);
            $this->ok($r['code'] === 200 && ($r['json']['ok'] ?? false) === true, 'Pause-timer 600 detik -> 200');
            $dlSesudah = (string) model(AttemptModel::class)->find((int) $att2['id'])['deadline_at'];
            $this->ok(strtotime($dlSesudah) - strtotime($dlSebelum) === 600, 'deadline_at mundur tepat 600 detik via pause-timer');
            $this->ok(($r['json']['sisa_detik'] ?? 0) > 0, 'Pause-timer mengembalikan sisa_detik > 0');
            $r = $this->apiJson('POST', 'api/v1/ujian/' . $ids['exam'] . '/pause-timer', ['pause_seconds' => 90000], $this->token2);
            $this->ok($r['code'] === 422, 'pause_seconds > 86400 -> 422');
            $r = $this->apiJson('POST', 'api/v1/ujian/' . $ids['exam'] . '/pause-timer', ['pause_seconds' => -5], $this->token2);
            $this->ok($r['code'] === 422, 'pause_seconds negatif -> 422');

            // ------------------------------------------------------- J. web esai
            CLI::newLine();
            CLI::write('J. Jalur web: lembar kerja esai + autosave teks', 'yellow');
            $this->loginWebSiswa($tok2);
            $kerja = $this->getWeb('siswa/kerjakan/' . $ids['exam'], $this->jarWeb);
            $this->ok($kerja['code'] === 200, "Lembar kerja web 200 (dapat {$kerja['code']})");
            $this->ok(substr_count($kerja['body'], 'class="esai-input"') === 2, 'Lembar kerja merender 2 textarea esai');
            $this->ok(str_contains($kerja['body'], 'Esai yang harus selamat'), 'Teks esai siswa tampil di lembar kerja (resume)');
            $csrf = $this->csrf($kerja['body']);
            $r = $this->postWeb('siswa/jawab/' . $ids['exam'], [
                'question_id' => $es2,
                'jawaban'     => 'Esai via web autosave.',
                ($csrf[0] ?? 'csrf_test_name') => ($csrf[1] ?? ''),
            ], $this->jarWeb, true);
            $this->ok($r['code'] === 200, "Autosave esai via web 200 (dapat {$r['code']})");
            $peta2 = model(AnswerModel::class)->petaAttempt((int) $att2['id']);
            $this->ok(($peta2[$es2]['jawaban_teks'] ?? '') === 'Esai via web autosave.', 'Teks esai web tersimpan');
            // kumpulkan attempt siswa 2, lalu halaman hasil web harus menampilkan
            // "Menunggu penilaian" (skor NULL karena esai belum dinilai)
            $r = $this->apiJson('POST', 'api/v1/ujian/' . $ids['exam'] . '/selesai', [], $this->token2);
            $this->ok($r['code'] === 200 && array_key_exists('skor', $r['json']['hasil'] ?? []) && $r['json']['hasil']['skor'] === null, 'Selesai siswa 2 -> skor NULL (esai menunggu penilaian)');
            $g = $this->getWeb('siswa/hasil/' . $ids['exam'], $this->jarWeb);
            $this->ok($g['code'] === 200 && str_contains($g['body'], 'Menunggu penilaian'), 'Halaman hasil web menampilkan "Menunggu penilaian"');
        } finally {
            // ------------------------------------------------------- bersihkan
            foreach ([$ids['siswa'], $ids['siswa2']] as $sid) {
                if ($sid) {
                    $db->table('api_tokens')->where('student_id', $sid)->delete();
                    $db->table('attempts')->where('student_id', $sid)->delete();
                    $db->table('students')->where('id', $sid)->delete();
                }
            }
            foreach ([$ids['exam'], $ids['examSelfie']] as $eid) {
                if ($eid) {
                    $db->table('exams')->where('id', $eid)->delete();
                }
            }
            if ($ids['bank']) {
                $db->table('questions')->where('bank_id', $ids['bank'])->delete();
                $db->table('banks')->where('id', $ids['bank'])->delete();
            }
            if ($ids['admin']) {
                $db->table('admins')->where('id', $ids['admin'])->delete();
            }
            // jaring pengaman: hapus juga bila id meleset
            $db->table('admins')->where('username', '__apiadmin__')->delete();
            @unlink($this->jarWeb);
            @unlink($this->jarAdmin);
            CLI::newLine();
            CLI::write('Fixture dibersihkan.', 'cyan');
        }

        CLI::newLine();
        CLI::write("PASS: {$this->pass}   FAIL: {$this->fail}", $this->fail > 0 ? 'red' : 'green');

        return $this->fail > 0 ? EXIT_ERROR : EXIT_SUCCESS;
    }

    // ------------------------------------------------------------------ util

    private function ok(bool $cond, string $label): void
    {
        if ($cond) {
            $this->pass++;
            CLI::write('  PASS  ' . $label, 'green');

            return;
        }
        $this->fail++;
        CLI::write('  FAIL  ' . $label, 'red');
    }

    /** Request API dengan header Authorization opsional. */
    private function api(string $method, string $uri, ?string $token = null): array
    {
        return $this->req($method, $uri, null, null, $token);
    }

    private function apiJson(string $method, string $uri, array $data, ?string $token = null): array
    {
        return $this->req($method, $uri, $data, null, $token ?? $this->token, true);
    }

    private function uploadSelfie(int $examId, string $file, ?string $token): array
    {
        $ch = curl_init();
        curl_setopt_array($ch, [
            CURLOPT_URL            => $this->base . '/api/v1/ujian/' . $examId . '/selfie',
            CURLOPT_CUSTOMREQUEST  => 'POST',
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HEADER         => true,
            CURLOPT_TIMEOUT        => 40,
            CURLOPT_HTTPHEADER     => ['Authorization: Bearer ' . $token],
            CURLOPT_POSTFIELDS     => ['selfie' => new \CURLFile($file, 'image/jpeg', 'selfie.jpg')],
        ]);
        $body = (string) curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $hdrN = (int) curl_getinfo($ch, CURLINFO_HEADER_SIZE);
        curl_close($ch);
        $raw = substr($body, $hdrN);

        return ['code' => $code, 'body' => $raw, 'json' => json_decode($raw, true) ?? []];
    }

    private function buatJpegDummy(): string
    {
        $path = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'api-selfie-' . bin2hex(random_bytes(4)) . '.jpg';
        $img  = imagecreatetruecolor(100, 100);
        $putih = imagecolorallocate($img, 255, 255, 255);
        imagefilledrectangle($img, 0, 0, 99, 99, $putih);
        imagejpeg($img, $path, 80);
        imagedestroy($img);

        return $path;
    }

    private function loginAdmin(): void
    {
        $c = $this->csrfFor('admin/login', $this->jarAdmin);
        $r = $this->postWeb('admin/login', [
            'username' => '__apiadmin__',
            'password' => 'apitest123',
            ($c[0] ?? 'csrf_test_name') => ($c[1] ?? ''),
        ], $this->jarAdmin);
        if (! in_array($r['code'], [302, 303], true) || $this->getWeb('admin', $this->jarAdmin)['code'] !== 200) {
            throw new \RuntimeException('Login admin uji gagal.');
        }
    }

    private function loginWebSiswa(string $token): void
    {
        // siswa 2 sudah punya attempt; login web memakai NIS + token kartu
        $c = $this->csrfFor('login', $this->jarWeb);
        $r = $this->postWeb('login', [
            'nis'   => '__API002__',
            'token' => $token,
            ($c[0] ?? 'csrf_test_name') => ($c[1] ?? ''),
        ], $this->jarWeb);
        if (! in_array($r['code'], [302, 303], true)) {
            throw new \RuntimeException('Login web siswa uji gagal.');
        }
    }

    private function getWeb(string $uri, ?string $jar): array
    {
        return $this->req('GET', $uri, null, $jar);
    }

    private function postWeb(string $uri, array $data, ?string $jar, bool $ajax = false): array
    {
        return $this->req('POST', $uri, $data, $jar, null, false, $ajax);
    }

    /** @return array{0:string,1:string}|null */
    private function csrfFor(string $uri, string $jar): ?array
    {
        return $this->csrf($this->getWeb($uri, $jar)['body']);
    }

    /** @return array{0:string,1:string}|null [nama, hash] */
    private function csrf(string $html): ?array
    {
        if (preg_match('/CSRF = \{ name: "([^"]+)", hash: "([^"]+)"/', $html, $m)) {
            return [$m[1], $m[2]];
        }
        if (preg_match('/name="([^"]*csrf[^"]*)"\s+value="([^"]+)"/i', $html, $m)) {
            return [$m[1], $m[2]];
        }

        return null;
    }

    /**
     * cURL dengan CUSTOMREQUEST eksplisit — CURLOPT_POST saja membuat GET
     * berikutnya tetap terkirim sebagai POST.
     */
    private function req(
        string $method,
        string $uri,
        ?array $data,
        ?string $jar,
        ?string $token = null,
        bool $json = false,
        bool $ajax = false
    ): array {
        $ch      = curl_init();
        $headers = [];
        if ($token !== null) {
            $headers[] = 'Authorization: Bearer ' . $token;
        }
        if ($ajax) {
            $headers[] = 'X-Requested-With: XMLHttpRequest';
        }
        if ($json) {
            $headers[] = 'Content-Type: application/json';
        }
        $opts = [
            CURLOPT_URL            => $this->base . '/' . ltrim($uri, '/'),
            CURLOPT_CUSTOMREQUEST  => $method,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_HEADER         => true,
            CURLOPT_TIMEOUT        => 20,
            CURLOPT_HTTPHEADER     => $headers,
        ];
        if ($jar !== null) {
            $opts[CURLOPT_COOKIEJAR]  = $jar;
            $opts[CURLOPT_COOKIEFILE] = $jar;
        }
        if ($data !== null) {
            $opts[CURLOPT_POSTFIELDS] = $json ? json_encode($data) : http_build_query($data);
        }
        curl_setopt_array($ch, $opts);

        $body = (string) curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $hdrN = (int) curl_getinfo($ch, CURLINFO_HEADER_SIZE);
        curl_close($ch);

        $head = substr($body, 0, $hdrN);
        $body = substr($body, $hdrN);
        $loc  = preg_match('/^Location:\s*(\S+)/mi', $head, $m) ? $m[1] : '';

        return ['code' => $code, 'body' => $body, 'location' => $loc, 'json' => json_decode($body, true) ?? []];
    }
}
