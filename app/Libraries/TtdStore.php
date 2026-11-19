<?php

namespace App\Libraries;

use RuntimeException;

/**
 * Penyimpanan tanda tangan digital siswa.
 *
 * Mengikuti pola SelfieStore:
 *  - File disimpan di luar public/ (writable/uploads/ttd) sehingga
 *    TIDAK bisa diakses langsung — hanya lewat controller yang memeriksa
 *    sesi siswa/admin.
 *  - Input berupa data-URL PNG dari canvas browser
 *    ("data:image/png;base64,..."), bukan file upload.
 *  - PNG hasil coretan biasanya berlatar transparan; saat disimpan
 *    ditempel ke latar putih supaya terbaca jelas di Excel/PDF hasil cetak.
 *  - Nama file dibuat sendiri: {exam}_{student}_{hash8}.png sehingga
 *    tidak bisa dipakai path traversal / double extension.
 */
class TtdStore
{
    /** Batas keras ukuran PNG hasil decode (byte). */
    public const MAX_BYTES = 500 * 1024; // 500 KB

    private const MAX_WIDTH = 600;

    private string $root;

    public function __construct()
    {
        $this->root = rtrim(WRITEPATH . 'uploads' . DIRECTORY_SEPARATOR . 'ttd', DIRECTORY_SEPARATOR);
        if (! is_dir($this->root)) {
            mkdir($this->root, 0775, true);
        }
    }

    public function root(): string
    {
        return $this->root;
    }

    /**
     * Simpan data-URL PNG dari canvas.
     *
     * @return array{full:string,size:int,width:int,height:int,hash:string}
     *         path relatif (terhadap root) + metadata
     */
    public function simpan(string $dataUrl, int $examId, int $studentId): array
    {
        if (! preg_match('#^data:image/png;base64,([A-Za-z0-9+/=]+)$#', trim($dataUrl), $m)) {
            throw new RuntimeException('Tanda tangan harus berupa gambar PNG dari canvas.');
        }
        $bin = base64_decode($m[1], true);
        if ($bin === false || $bin === '') {
            throw new RuntimeException('Tanda tangan tidak dapat dibaca.');
        }
        if (strlen($bin) > self::MAX_BYTES) {
            throw new RuntimeException('Tanda tangan terlalu besar (maks 500 KB).');
        }

        // validasi isi gambar sungguhan, bukan cuma klaim data-URL
        $info = @getimagesizefromstring($bin);
        if ($info === false || $info[2] !== IMAGETYPE_PNG) {
            throw new RuntimeException('Tanda tangan harus berupa gambar PNG.');
        }
        [$w, $h] = [(int) $info[0], (int) $info[1]];
        if ($w < 20 || $h < 10 || $w > 2000 || $h > 1000) {
            throw new RuntimeException('Ukuran tanda tangan tidak wajar.');
        }

        $src = @imagecreatefromstring($bin);
        if ($src === false) {
            throw new RuntimeException('Tanda tangan tidak dapat dibaca.');
        }

        // scale-down bila lebih lebar dari batas, lalu tempel ke latar putih
        $r  = min(1, self::MAX_WIDTH / $w);
        $tw = max(1, (int) round($w * $r));
        $th = max(1, (int) round($h * $r));
        $dst = imagecreatetruecolor($tw, $th);
        $putih = imagecolorallocate($dst, 255, 255, 255);
        imagefilledrectangle($dst, 0, 0, $tw, $th, $putih);
        imagecopyresampled($dst, $src, 0, 0, 0, 0, $tw, $th, $w, $h);
        imagedestroy($src);

        // nama file dari hash isi akhir (stabil & tidak bisa ditebak isinya)
        $tmp = tempnam(sys_get_temp_dir(), 'ttd');
        imagepng($dst, $tmp, 6);
        imagedestroy($dst);
        $hash = hash_file('sha256', $tmp);
        $rel  = sprintf('%d_%d_%s.png', $examId, $studentId, substr($hash, 0, 8));
        $abs  = $this->root . DIRECTORY_SEPARATOR . $rel;
        rename($tmp, $abs);
        clearstatcache(true, $abs);

        return [
            'full'   => $rel,
            'size'   => (int) filesize($abs),
            'width'  => $tw,
            'height' => $th,
            'hash'   => $hash,
        ];
    }

    /** Hapus file dari path relatif (dipakai saat ganti record). */
    public function hapus(?string $rel): void
    {
        if (! is_string($rel) || $rel === '') {
            return;
        }
        if (! preg_match('/^\d+_\d+_[a-f0-9]{8}\.png$/i', $rel)) {
            return;
        }
        $abs = $this->root . DIRECTORY_SEPARATOR . $rel;
        if (is_file($abs)) {
            @unlink($abs);
        }
    }

    /**
     * Baca file untuk disajikan (sudah divalidasi di controller).
     * Return ['path' => absolute, 'mime' => 'image/png'] atau null.
     */
    public function baca(string $rel): ?array
    {
        $abs = $this->path($rel);
        if ($abs === null) {
            return null;
        }

        return ['path' => $abs, 'mime' => 'image/png'];
    }

    /** Path absolut file TTD, atau null bila nama tidak valid / file tidak ada. */
    public function path(string $rel): ?string
    {
        // cegah traversal: hanya nama file datar hasil simpan()
        if (! preg_match('/^\d+_\d+_[a-f0-9]{8}\.png$/i', $rel)) {
            return null;
        }
        $abs = $this->root . DIRECTORY_SEPARATOR . $rel;
        if (! is_file($abs)) {
            return null;
        }

        return $abs;
    }
}
