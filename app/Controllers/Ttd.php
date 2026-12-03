<?php

namespace App\Controllers;

use App\Libraries\TtdStore;
use App\Models\ExamModel;
use App\Models\TtdModel;

/**
 * Tanda tangan digital untuk siswa: halaman canvas + endpoint simpan AJAX.
 * Pengganti absen selfie — siswa menggambar TTD di layar sebelum ujian,
 * bukan foto wajah. PNG hasil canvas disimpan lewat TtdStore (latar putih),
 * DB hanya menampung metadata. Tanda tangan ulang menimpa yang lama.
 */
class Ttd extends BaseController
{
    /** Ambil + validasi konteks ujian milik siswa ini. */
    private function konteks(int $examId): ?array
    {
        $siswa = $this->siswa();
        if (! $siswa) {
            return null;
        }
        $exam = model(ExamModel::class)->withBank($examId);
        if (! $exam || (int) $exam['aktif'] !== 1 || ExamModel::statusWaktu($exam, time()) !== 'berlangsung') {
            return null;
        }
        if ($exam['kelas'] !== '*' && ! in_array($siswa['kelas'], array_map('trim', explode(',', (string) $exam['kelas'])), true)) {
            return null;
        }
        return [$siswa, $exam];
    }

    /** Halaman tanda tangan. */
    public function index(int $examId)
    {
        $ctx = $this->konteks($examId);
        if ($ctx === null) {
            return redirect()->to(site_url('siswa'))->with('error', 'Ujian tidak tersedia untuk tanda tangan.');
        }
        [$siswa, $exam] = $ctx;

        // sudah pernah tanda tangan -> langsung boleh mulai
        $sudah = model(TtdModel::class)->untukSiswa($examId, (int) $siswa['id']);

        return view('siswa/ttd', [
            'title' => 'Tanda Tangan — ' . $exam['nama'],
            'siswa' => $siswa,
            'exam'  => $exam,
            'sudah' => $sudah,
            'tokenUjian' => trim((string) $this->request->getGet('token')),
        ]);
    }

    /**
     * Simpan TTD (AJAX). Terima 'ttd' sebagai data-URL PNG, baik lewat
     * form-data maupun JSON. Simpan ulang menimpa: file lama dihapus,
     * DB tetap 1 baris/siswa/ujian.
     */
    public function upload(int $examId)
    {
        $ctx = $this->konteks($examId);
        if ($ctx === null) {
            return $this->json(['ok' => false, 'error' => 'Ujian tidak tersedia.'], 403);
        }
        [$siswa, $exam] = $ctx;

        $dataUrl = (string) $this->request->getPost('ttd');
        if ($dataUrl === '') {
            $json = $this->request->getJSON();
            $dataUrl = (string) ($json->ttd ?? '');
        }
        if ($dataUrl === '') {
            return $this->json(['ok' => false, 'error' => 'Tanda tangan belum digambar.'], 422);
        }

        $store = new TtdStore();
        $model = model(TtdModel::class);
        $lama  = $model->untukSiswa($examId, (int) $siswa['id']);

        try {
            $meta = $store->simpan($dataUrl, $examId, (int) $siswa['id']);
        } catch (\Throwable $e) {
            return $this->json(['ok' => false, 'error' => $e->getMessage()], 422);
        }

        $data = [
            'exam_id'    => $examId,
            'student_id' => (int) $siswa['id'],
            'file_path'  => $meta['full'],
            'file_size'  => $meta['size'],
            'width'      => $meta['width'],
            'height'     => $meta['height'],
            'hash'       => $meta['hash'],
            'ip'         => $this->request->getIPAddress(),
        ];

        if ($lama) {
            $model->update((int) $lama['id'], $data);
            if ($lama['file_path'] !== $meta['full']) {
                $store->hapus($lama['file_path']);
            }
        } else {
            $model->insert($data);
        }

        return $this->json([
            'ok'    => true,
            'kb'    => round($meta['size'] / 1024),
            'gambar' => site_url('siswa/ttd/' . $examId . '/lihat/' . $meta['full']),
        ]);
    }

    /**
     * Sajikan gambar TTD milik siswa sendiri (satu-satunya akses non-admin).
     */
    public function lihat(int $examId, string $nama)
    {
        $ctx = $this->konteks($examId);
        if ($ctx === null) {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        }
        [$siswa] = $ctx;

        // hanya file milik siswa ini sendiri
        if (! preg_match('/^' . preg_quote($examId . '_' . $siswa['id'] . '_', '/') . '[a-f0-9]{8}\.png$/i', $nama)) {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        }

        $store = new TtdStore();
        $f = $store->baca($nama);
        if ($f === null) {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        }

        return $this->response
            ->setContentType($f['mime'])
            ->noCache()
            ->setBody(file_get_contents($f['path']));
    }

    private function json(array $d, int $status = 200)
    {
        return $this->response->setJSON($d)->setStatusCode($status);
    }
}
