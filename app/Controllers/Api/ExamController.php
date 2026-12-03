<?php

namespace App\Controllers\Api;

use App\Libraries\ExamService;
use App\Libraries\SelfieStore;
use App\Models\AnswerModel;
use App\Models\AttemptModel;
use App\Models\ExamModel;
use App\Models\QuestionModel;
use App\Models\SelfieModel;

/**
 * API v1 ujian siswa (aplikasi Android).
 *
 * Semua endpoint di sini memakai token API (filter apiAuth), BUKAN sesi.
 * Logika ujian (buat attempt, urutan soal, penilaian) dipakai ulang dari
 * ExamService / AttemptModel — sama persis dengan jalur web.
 *
 * Kebijakan sinkronisasi offline (diputuskan Pian 17 Nov 2026, OPSI 3):
 * jawaban tersimpan lokal di HP selama offline, lalu tersinkron ke server
 * setelah online; DEADLINE MUNDUR selama offline — aplikasi mengirim
 * `offline_seconds` (durasi offline, maks 86400 dtk/sinkronisasi) bersama
 * batch jawaban, server menggeser deadline_at sejauh itu (mekanisme yang
 * sama dengan pause-timer), sehingga jawaban yang tadinya "telat" dihitung
 * tepat waktu. Sebagai jaring pengaman, jawaban yang tetap telat setelah
 * perpanjangan pun TETAP diterima & disimpan (ditandai
 * "sinkronisasi_telat": true) — tidak ada jawaban siswa yang hilang diam-diam.
 */
class ExamController extends BaseApi
{
    // ------------------------------------------------------------------ daftar

    /** GET /api/v1/ujian — daftar ujian untuk kelas siswa + status attempt. */
    public function daftar()
    {
        $siswa = $this->siswa();
        $peta  = model(AttemptModel::class)->petaSiswa((int) $siswa['id']);

        $out = [];
        foreach (model(ExamModel::class)->untukSiswa((string) $siswa['kelas']) as $e) {
            $a = $peta[(int) $e['id']] ?? null;
            $out[] = $this->ringkasanUjian($e, $a);
        }

        return $this->json(['ok' => true, 'ujian' => $out]);
    }

    /** GET /api/v1/ujian/{id} — detail + flag pintu masuk + status attempt. */
    public function detail(int $examId)
    {
        $siswa = $this->siswa();
        $exam  = model(ExamModel::class)->withBank($examId);
        if (! $exam) {
            return $this->json(['ok' => false, 'error' => 'Ujian tidak ditemukan.'], 404);
        }
        if (! ExamModel::untukKelas($exam, (string) $siswa['kelas'])) {
            return $this->json(['ok' => false, 'error' => 'Ujian ini bukan untuk kelas Anda.'], 403);
        }

        $attempt = model(AttemptModel::class)->findAktif($examId, (int) $siswa['id']);
        $jumlah  = count(model(QuestionModel::class)->idsUntukUjian(
            (int) $exam['bank_id'],
            (int) $exam['jumlah_soal'],
            false
        ));

        $data = $this->ringkasanUjian($exam, $attempt);
        $data['jumlah_soal']   = $jumlah;
        $data['butuh_token']   = ! empty($exam['token']);
        $data['butuh_selfie']  = (int) ($exam['absen_selfie'] ?? 0) === 1
            && ! model(SelfieModel::class)->untukSiswa($examId, (int) $siswa['id']);

        return $this->json(['ok' => true, 'ujian' => $data]);
    }

    // ------------------------------------------------------------------ mulai

    /**
     * POST /api/v1/ujian/{id}/mulai — buat attempt + kembalikan seluruh soal
     * (agar aplikasi bisa mengerjakan offline).
     * Body JSON opsional: {"token": "<token ujian>"} bila ujian bertoken.
     */
    public function mulai(int $examId)
    {
        $siswa = $this->siswa();
        $exam  = model(ExamModel::class)->withBank($examId);
        $cek   = $this->cekAkses($exam, $siswa);
        if ($cek !== null) {
            return $cek;
        }

        $attemptModel = model(AttemptModel::class);
        $attempt      = $attemptModel->findAktif($examId, (int) $siswa['id']);

        if ($attempt && $attempt['status'] === 'selesai') {
            return $this->json([
                'ok'            => false,
                'sudah_selesai' => true,
                'error'         => 'Ujian sudah selesai dikerjakan.',
            ], 409);
        }

        if (! $attempt) {
            // Absen selfie wajib sebelum attempt dibuat (anti-joki).
            if ((int) ($exam['absen_selfie'] ?? 0) === 1
                && ! model(SelfieModel::class)->untukSiswa($examId, (int) $siswa['id'])) {
                return $this->json([
                    'ok'           => false,
                    'butuh_selfie' => true,
                    'error'        => 'Wajib absen selfie sebelum mulai.',
                ], 403);
            }

            if (! empty($exam['token'])) {
                $kirim = strtoupper(trim((string) ($this->badan()['token'] ?? '')));
                if ($kirim !== strtoupper((string) $exam['token'])) {
                    return $this->json([
                        'ok'          => false,
                        'butuh_token' => true,
                        'error'       => 'Token ujian salah.',
                    ], 403);
                }
            }

            $attempt = ExamService::buatAttempt($exam, (int) $siswa['id'], $this->request->getIPAddress());
        }

        return $this->json([
            'ok'          => true,
            'attempt_id'  => (int) $attempt['id'],
            'started_at'  => $attempt['started_at'],
            'deadline_at' => $attempt['deadline_at'],
            'sisa_detik'  => max(0, strtotime((string) $attempt['deadline_at']) - time()),
            'soal'        => $this->soalPayload($exam, $attempt),
        ]);
    }

    // ------------------------------------------------------------------ soal

    /** GET /api/v1/ujian/{id}/soal — soal attempt ini, TANPA kunci jawaban. */
    public function soal(int $examId)
    {
        $siswa = $this->siswa();
        $exam  = model(ExamModel::class)->withBank($examId);
        $cek   = $this->cekAkses($exam, $siswa);
        if ($cek !== null) {
            return $cek;
        }

        $attempt = model(AttemptModel::class)->findAktif($examId, (int) $siswa['id']);
        if (! $attempt) {
            return $this->json(['ok' => false, 'error' => 'Ujian belum dimulai.'], 409);
        }
        if ($attempt['status'] === 'selesai') {
            return $this->json(['ok' => false, 'sudah_selesai' => true, 'error' => 'Ujian sudah selesai.'], 409);
        }
        if (time() >= strtotime((string) $attempt['deadline_at'])) {
            model(AttemptModel::class)->finalisasi((int) $attempt['id']);

            return $this->json(['ok' => false, 'habis' => true, 'error' => 'Waktu habis.'], 409);
        }

        return $this->json([
            'ok'          => true,
            'attempt_id'  => (int) $attempt['id'],
            'deadline_at' => $attempt['deadline_at'],
            'sisa_detik'  => max(0, strtotime((string) $attempt['deadline_at']) - time()),
            'soal'        => $this->soalPayload($exam, $attempt),
        ]);
    }

    // ------------------------------------------------------------------ jawab

    /**
     * POST /api/v1/ujian/{id}/jawab — autosave tunggal atau batch.
     * Tunggal: {"question_id": 12, "jawaban": "B", "ragu": false}
     * Batch:   {"jawaban": [{"question_id": 12, "jawaban": "B"}, ...]}
     * Esai: "jawaban" berisi teks bebas (maks 5000 karakter).
     *
     * Sinkronisasi offline (kebijakan OPSI 3, diputuskan Pian 17 Nov 2026):
     * aplikasi boleh menyertakan "offline_seconds" (0..86400) — durasi HP
     * offline sejak jawaban terakhir tersimpan. Server menggeser deadline
     * attempt sejauh itu (mekanisme pause-timer) SEBELUM menilai telat
     * tidaknya jawaban, sehingga jawaban hasil sinkronisasi dihitung tepat
     * waktu. Tanpa field ini, jawaban yang tiba setelah deadline tetap
     * diterima & disimpan sebagai jaring pengaman (sinkronisasi_telat: true).
     */
    public function jawab(int $examId)
    {
        $siswa = $this->siswa();
        $exam  = model(ExamModel::class)->withBank($examId);
        $cek   = $this->cekAkses($exam, $siswa);
        if ($cek !== null) {
            return $cek;
        }

        $attempt = model(AttemptModel::class)->findAktif($examId, (int) $siswa['id']);
        if (! $attempt || $attempt['status'] === 'selesai') {
            return $this->json(['ok' => false, 'error' => 'Ujian sudah ditutup.'], 409);
        }

        $input = $this->badan();

        // Deadline mundur selama offline (OPSI 3): geser deadline dulu,
        // baru nilai telat tidaknya jawaban.
        $offlineSeconds = $input['offline_seconds'] ?? null;
        $deadlineMundur = 0;
        if ($offlineSeconds !== null) {
            $offlineSeconds = filter_var($offlineSeconds, FILTER_VALIDATE_INT);
            if ($offlineSeconds === false || $offlineSeconds < 0 || $offlineSeconds > 86400) {
                return $this->json(['ok' => false, 'error' => 'offline_seconds harus 0..86400 detik.'], 422);
            }
            if ($offlineSeconds > 0) {
                $deadlineBaru = strtotime((string) $attempt['deadline_at']) + $offlineSeconds;
                model(AttemptModel::class)->update((int) $attempt['id'], [
                    'deadline_at' => date('Y-m-d H:i:s', $deadlineBaru),
                ]);
                $attempt['deadline_at'] = date('Y-m-d H:i:s', $deadlineBaru);
                $deadlineMundur         = $offlineSeconds;
            }
        }

        // Jawaban yang tetap telat setelah perpanjangan deadline tetap
        // diterima & disimpan (jaring pengaman — tidak ada jawaban yang hilang).
        $telat = time() >= strtotime((string) $attempt['deadline_at']);

        $items = $input['jawaban'] ?? null;
        if (! is_array($items)) {
            $items = [[
                'question_id' => $input['question_id'] ?? null,
                'jawaban'     => $input['jawaban'] ?? '',
                'ragu'        => $input['ragu'] ?? null,
            ]];
        }

        $urutan = model(AttemptModel::class)->urutanIds($attempt);
        $mapSoal = [];
        foreach (model(QuestionModel::class)->whereIn('id', $urutan)->findAll() as $q) {
            $mapSoal[(int) $q['id']] = $q;
        }

        $answerModel = model(AnswerModel::class);
        $disimpan = 0;
        $ditolak  = [];

        foreach ($items as $i => $item) {
            if (! is_array($item)) {
                $ditolak[] = ['index' => $i, 'error' => 'Format jawaban tidak valid.'];
                continue;
            }
            $qid = (int) ($item['question_id'] ?? 0);
            if (! in_array($qid, $urutan, true) || ! isset($mapSoal[$qid])) {
                $ditolak[] = ['question_id' => $qid, 'error' => 'Soal tidak valid.'];
                continue;
            }
            $soal = $mapSoal[$qid];
            $ragu = $item['ragu'] ?? null;
            $ragu = $ragu === null ? null : (bool) (int) $ragu;

            if (($soal['tipe'] ?? 'pg') === 'esai') {
                $teks = cbt_bersihkan_office((string) ($item['jawaban'] ?? ''));
                if (mb_strlen($teks) > 5000) {
                    $ditolak[] = ['question_id' => $qid, 'error' => 'Jawaban esai maksimal 5000 karakter.'];
                    continue;
                }
                $answerModel->simpanTeks((int) $attempt['id'], $qid, $teks === '' ? null : $teks, $ragu);
            } else {
                $jawaban = strtoupper(trim((string) ($item['jawaban'] ?? '')));
                if ($jawaban !== '' && ! in_array($jawaban, ['A', 'B', 'C', 'D', 'E'], true)) {
                    $ditolak[] = ['question_id' => $qid, 'error' => 'Pilihan tidak valid.'];
                    continue;
                }
                $answerModel->simpan((int) $attempt['id'], $qid, $jawaban === '' ? null : $jawaban, $ragu);
            }
            $disimpan++;
        }

        return $this->json([
            'ok'                => true,
            'disimpan'          => $disimpan,
            'ditolak'           => $ditolak,
            'sisa_detik'        => max(0, strtotime((string) $attempt['deadline_at']) - time()),
            'deadline_at'       => $attempt['deadline_at'],
            // OPSI 3: berapa detik deadline dimundurkan oleh sinkronisasi ini.
            'deadline_mundur_detik' => $deadlineMundur,
            // Jaring pengaman: true bila jawaban tetap tiba setelah deadline
            // (sudah dimundurkan pun) — jawaban tetap disimpan.
            'sinkronisasi_telat' => $telat,
        ]);
    }

    // ------------------------------------------------------------------ selesai

    /** POST /api/v1/ujian/{id}/selesai — kumpulkan & nilai (PG langsung, esai menunggu guru). */
    public function selesai(int $examId)
    {
        $siswa = $this->siswa();
        $exam  = model(ExamModel::class)->withBank($examId);
        if (! $exam) {
            return $this->json(['ok' => false, 'error' => 'Ujian tidak ditemukan.'], 404);
        }
        if (! ExamModel::untukKelas($exam, (string) $siswa['kelas'])) {
            return $this->json(['ok' => false, 'error' => 'Ujian ini bukan untuk kelas Anda.'], 403);
        }

        $attempt = model(AttemptModel::class)->findAktif($examId, (int) $siswa['id']);
        if (! $attempt) {
            return $this->json(['ok' => false, 'error' => 'Ujian belum dikerjakan.'], 409);
        }

        $attempt = model(AttemptModel::class)->finalisasi((int) $attempt['id']);

        return $this->json(['ok' => true, 'hasil' => $this->ringkasanHasil($exam, $attempt)]);
    }

    // ------------------------------------------------------------------ hasil

    /** GET /api/v1/ujian/{id}/hasil — hormati tampilkan_hasil; skor NULL = menunggu penilaian esai. */
    public function hasil(int $examId)
    {
        $siswa = $this->siswa();
        $exam  = model(ExamModel::class)->withBank($examId);
        if (! $exam) {
            return $this->json(['ok' => false, 'error' => 'Ujian tidak ditemukan.'], 404);
        }
        if (! ExamModel::untukKelas($exam, (string) $siswa['kelas'])) {
            return $this->json(['ok' => false, 'error' => 'Ujian ini bukan untuk kelas Anda.'], 403);
        }

        $attempt = model(AttemptModel::class)->findAktif($examId, (int) $siswa['id']);
        if (! $attempt) {
            return $this->json(['ok' => false, 'error' => 'Data hasil tidak ditemukan.'], 404);
        }

        if ($attempt['status'] !== 'selesai') {
            if (time() < strtotime((string) $attempt['deadline_at'])) {
                return $this->json(['ok' => false, 'error' => 'Ujian masih berlangsung.'], 409);
            }
            $attempt = model(AttemptModel::class)->finalisasi((int) $attempt['id']);
        }

        if ((int) $exam['tampilkan_hasil'] !== 1) {
            return $this->json(['ok' => false, 'error' => 'Jawaban Anda sudah dikumpulkan dan disimpan.'], 403);
        }

        return $this->json(['ok' => true, 'hasil' => $this->ringkasanHasil($exam, $attempt)]);
    }

    // ------------------------------------------------------------------ selfie

    /**
     * POST /api/v1/ujian/{id}/selfie — upload absen selfie (multipart, field `selfie`).
     * Memakai ulang SelfieStore + SelfieModel seperti jalur web.
     */
    public function selfie(int $examId)
    {
        $siswa = $this->siswa();
        $exam  = model(ExamModel::class)->withBank($examId);
        $cek   = $this->cekAkses($exam, $siswa);
        if ($cek !== null) {
            return $cek;
        }

        $file = $this->request->getFile('selfie');
        if ($file === null || ! $file->isValid()) {
            return $this->json(['ok' => false, 'error' => 'Foto tidak diterima.'], 422);
        }

        $store = new SelfieStore();
        $model = model(SelfieModel::class);
        $lama  = $model->untukSiswa($examId, (int) $siswa['id']);

        try {
            $meta = $store->simpan($file, $examId, (int) $siswa['id']);
        } catch (\Throwable $e) {
            return $this->json(['ok' => false, 'error' => $e->getMessage()], 422);
        }

        $data = [
            'exam_id'    => $examId,
            'student_id' => (int) $siswa['id'],
            'file_path'  => $meta['full'],
            'thumb_path' => $meta['thumb'],
            'file_size'  => $meta['size'],
            'thumb_size' => $meta['thumb_size'],
            'width'      => $meta['width'],
            'height'     => $meta['height'],
            'hash'       => $meta['hash'],
            'ip'         => $this->request->getIPAddress(),
        ];

        if ($lama) {
            $model->update((int) $lama['id'], $data);
            if ($lama['file_path'] !== $meta['full']) {
                $store->hapus($lama['file_path'], $lama['thumb_path']);
            }
        } else {
            $model->insert($data);
        }

        return $this->json(['ok' => true, 'kb' => round($meta['size'] / 1024)]);
    }

    // ------------------------------------------------------------------ pause-timer

    /**
     * POST /api/v1/ujian/{id}/pause-timer — tambah detik gangguan ke deadline.
     * Body JSON: {"pause_seconds": 120}. Maks 86400 detik.
     */
    public function pauseTimer(int $examId)
    {
        $siswa = $this->siswa();
        $exam  = model(ExamModel::class)->withBank($examId);
        $cek   = $this->cekAkses($exam, $siswa);
        if ($cek !== null) {
            return $cek;
        }

        $attemptModel = model(AttemptModel::class);
        $attempt = $attemptModel->findAktif($examId, (int) $siswa['id']);
        if (! $attempt || $attempt['status'] !== 'berlangsung') {
            return $this->json(['ok' => false, 'error' => 'Ujian sudah ditutup.'], 409);
        }

        $pauseSeconds = filter_var($this->badan()['pause_seconds'] ?? null, FILTER_VALIDATE_INT);
        if ($pauseSeconds === false || $pauseSeconds < 0 || $pauseSeconds > 86400) {
            return $this->json(['ok' => false, 'error' => 'Durasi gangguan tidak valid.'], 422);
        }

        $deadline = strtotime((string) $attempt['deadline_at']);
        if (time() >= $deadline) {
            $attemptModel->finalisasi((int) $attempt['id']);

            return $this->json(['ok' => false, 'habis' => true, 'error' => 'Waktu ujian habis.'], 409);
        }

        if ($pauseSeconds > 0) {
            $deadline += $pauseSeconds;
            $attemptModel->update((int) $attempt['id'], [
                'deadline_at' => date('Y-m-d H:i:s', $deadline),
            ]);
        }

        return $this->json([
            'ok'         => true,
            'sisa_detik' => max(0, $deadline - time()),
        ]);
    }

    // ------------------------------------------------------------------ util

    /**
     * Gerbang akses ujian untuk API: ujian ada, kelas cocok, jadwal
     * sedang berlangsung. Mengembalikan respons JSON error, atau null
     * bila lolos.
     */
    private function cekAkses(?array $exam, ?array $siswa)
    {
        if (! $exam) {
            return $this->json(['ok' => false, 'error' => 'Ujian tidak ditemukan.'], 404);
        }
        if (! ExamModel::untukKelas($exam, (string) $siswa['kelas'])) {
            return $this->json(['ok' => false, 'error' => 'Ujian ini bukan untuk kelas Anda.'], 403);
        }
        $status = ExamModel::statusWaktu($exam);
        if ($status !== 'berlangsung') {
            return $this->json([
                'ok'           => false,
                'status_waktu' => $status,
                'error'        => match ($status) {
                    'belum'    => 'Ujian belum dimulai.',
                    'lewat'    => 'Ujian sudah berakhir.',
                    'nonaktif' => 'Ujian dinonaktifkan oleh admin.',
                    default    => 'Ujian tidak dapat diakses.',
                },
            ], 409);
        }

        return null;
    }

    private function ringkasanUjian(array $exam, ?array $attempt): array
    {
        return [
            'id'           => (int) $exam['id'],
            'nama'         => $exam['nama'],
            'bank'         => $exam['bank_nama'] ?? null,
            'mapel'        => $exam['bank_mapel'] ?? null,
            'durasi_menit' => (int) $exam['durasi_menit'],
            'mulai_at'     => $exam['mulai_at'],
            'selesai_at'   => $exam['selesai_at'],
            'status_waktu' => ExamModel::statusWaktu($exam),
            'attempt'      => $attempt ? [
                'status'          => $attempt['status'],
                'skor'            => $attempt['skor'] === null ? null : (float) $attempt['skor'],
                'perlu_penilaian' => (int) ($attempt['perlu_penilaian'] ?? 0) === 1,
                'deadline_at'     => $attempt['deadline_at'],
            ] : null,
        ];
    }

    private function ringkasanHasil(array $exam, array $attempt): array
    {
        return [
            'ujian'             => $exam['nama'],
            'status'            => $attempt['status'],
            'skor'              => $attempt['skor'] === null ? null : (float) $attempt['skor'],
            'menunggu_penilaian' => $attempt['skor'] === null,
            'perlu_penilaian'   => (int) ($attempt['perlu_penilaian'] ?? 0) === 1,
            'benar'             => (int) $attempt['benar'],
            'salah'             => (int) $attempt['salah'],
            'kosong'            => (int) $attempt['kosong'],
            'submitted_at'      => $attempt['submitted_at'],
        ];
    }

    /**
     * Soal attempt ini untuk aplikasi. KUNCI JAWABAN TIDAK PERNAH disertakan.
     * Soal esai tidak punya 'opsi'; soal PG tidak punya 'jawaban_teks'.
     *
     * @return list<array>
     */
    private function soalPayload(array $exam, array $attempt): array
    {
        $ids   = model(AttemptModel::class)->urutanIds($attempt);
        $soal  = ExamService::soalTerurut($ids, (bool) $exam['acak_opsi'], (int) $attempt['id']);
        $jawab = model(AnswerModel::class)->petaAttempt((int) $attempt['id']);

        $out = [];
        foreach ($soal as $i => $q) {
            $item = [
                'id'     => (int) $q['id'],
                'no'     => $i + 1,
                'tipe'   => (string) ($q['tipe'] ?? 'pg'),
                'teks'   => $q['teks'],
                'gambar' => ! empty($q['gambar']) ? base_url('uploads/soal/' . $q['gambar']) : null,
                'bobot'  => (int) $q['bobot'],
                'ragu'   => ! empty($jawab[$q['id']]['ragu']),
            ];
            if (($q['tipe'] ?? 'pg') === 'pg') {
                $opsi = [];
                foreach ($q['urut_opsi'] as $k) {
                    $opsi[$k] = $q['opsi_' . strtolower($k)];
                }
                $item['opsi']    = $opsi;
                $item['jawaban'] = $jawab[$q['id']]['jawaban'] ?? null;
            } else {
                $item['jawaban_teks'] = $jawab[$q['id']]['jawaban_teks'] ?? null;
            }
            $out[] = $item;
        }

        return $out;
    }
}
