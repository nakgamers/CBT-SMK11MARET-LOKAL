<?php

namespace App\Models;

use CodeIgniter\Model;

class QuestionModel extends Model
{
    protected $table         = 'questions';
    protected $primaryKey    = 'id';
    protected $returnType    = 'array';
    protected $useTimestamps = true;
    protected $allowedFields = [
        'bank_id', 'tipe', 'teks', 'gambar',
        'opsi_a', 'opsi_b', 'opsi_c', 'opsi_d', 'opsi_e',
        'kunci', 'bobot',
    ];

    /**
     * Aturan dasar PG. Untuk esai, opsi A-E + kunci tidak wajib — lihat
     * aturanUntuk() yang dipakai insert()/update() di bawah.
     */
    protected $validationRules = [
        'bank_id' => 'required|is_natural_no_zero|is_not_unique[banks.id]',
        'teks'    => 'required',
        'tipe'    => 'permit_empty|in_list[pg,esai]',
        'opsi_a'  => 'required',
        'opsi_b'  => 'required',
        'opsi_c'  => 'required',
        'opsi_d'  => 'required',
        'opsi_e'  => 'required',
        'kunci'   => 'required|in_list[A,B,C,D,E]',
        'bobot'   => 'permit_empty|is_natural_no_zero',
    ];

    protected $validationMessages = [
        'bank_id' => ['is_not_unique' => 'Bank soal tidak ditemukan.'],
        'teks'    => ['required' => 'Pertanyaan wajib diisi.'],
        'tipe'    => ['in_list' => 'Tipe soal harus pg atau esai.'],
        'opsi_a'  => ['required' => 'Opsi A wajib diisi.'],
        'opsi_b'  => ['required' => 'Opsi B wajib diisi.'],
        'opsi_c'  => ['required' => 'Opsi C wajib diisi.'],
        'opsi_d'  => ['required' => 'Opsi D wajib diisi.'],
        'opsi_e'  => ['required' => 'Opsi E wajib diisi.'],
        'kunci'   => ['in_list' => 'Kunci jawaban harus A-E.'],
    ];

    /**
     * Aturan validasi kondisional per tipe soal:
     *  - esai: hanya teks (+ bobot) yang wajib; opsi & kunci boleh kosong.
     *  - pg: kelima opsi + kunci wajib seperti sebelumnya.
     */
    public function aturanUntuk(array $data): array
    {
        $tipe = strtolower(trim((string) ($data['tipe'] ?? 'pg'))) === 'esai' ? 'esai' : 'pg';

        $rules = [
            'bank_id' => 'required|is_natural_no_zero|is_not_unique[banks.id]',
            'teks'    => 'required',
            'tipe'    => 'permit_empty|in_list[pg,esai]',
            'bobot'   => 'permit_empty|is_natural_no_zero',
        ];

        if ($tipe === 'esai') {
            $rules['kunci'] = 'permit_empty|in_list[A,B,C,D,E]';
        } else {
            $rules['opsi_a'] = 'required';
            $rules['opsi_b'] = 'required';
            $rules['opsi_c'] = 'required';
            $rules['opsi_d'] = 'required';
            $rules['opsi_e'] = 'required';
            $rules['kunci']  = 'required|in_list[A,B,C,D,E]';
        }

        return $rules;
    }

    public function insert($data = null, bool $returnID = true)
    {
        if (is_array($data)) {
            $this->validationRules = $this->aturanUntuk($data);
        }

        return parent::insert($data, $returnID);
    }

    public function update($id = null, $data = null): bool
    {
        if (is_array($data)) {
            // update bisa parsial: gabungkan dengan baris lama agar aturan
            // kondisional (dan 'required' lain) dinilai terhadap data lengkap
            $gabung = $data;
            if (! isset($gabung['tipe']) && $id) {
                $lama = $this->find($id);
                if ($lama) {
                    $gabung = array_merge($lama, $data);
                }
            }
            $this->validationRules = $this->aturanUntuk($gabung);
        }

        return parent::update($id, $data);
    }

    /** Opsi pilihan ganda yang dipakai aplikasi ini. */
    public const OPSI = ['A', 'B', 'C', 'D', 'E'];

    public function byBank(int $bankId): array
    {
        return $this->where('bank_id', $bankId)->orderBy('id')->findAll();
    }

    /**
     * Ambil id soal untuk sebuah ujian, diacak/dipotong sesuai konfigurasi.
     *
     * @return list<int>
     */
    public function idsUntukUjian(int $bankId, int $jumlah, bool $acak): array
    {
        $b = $this->select('id')->where('bank_id', $bankId);
        $b = $acak ? $b->orderBy('id', 'RANDOM') : $b->orderBy('id', 'ASC');

        $ids = array_map('intval', array_column($b->findAll(), 'id'));

        return $jumlah > 0 ? array_slice($ids, 0, $jumlah) : $ids;
    }
}
