<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * API v1 + soal esai.
 *
 * Semua perubahan aditif dan idempotent (aman dijalankan ulang maupun
 * terhadap DB live yang sudah punya sebagian kolom):
 *  - questions.tipe ENUM('pg','esai') DEFAULT 'pg'
 *  - questions.kunci jadi NULL-able (esai tidak punya kunci)
 *  - answers.jawaban_teks / answers.nilai / answers.dinilai
 *  - attempts.perlu_penilaian (skor NULL sampai semua esai dinilai)
 *  - tabel api_tokens (token API ber-hash, BUKAN token kartu siswa)
 *
 * Sengaja TIDAK mengubah tipe answers.jawaban (tetap CHAR(1)) dan TIDAK
 * menambah nilai ENUM attempts.status — lihat laporan arsitektur §9-§10.
 */
class AddApiV1Esai extends Migration
{
    public function up(): void
    {
        // ------------------------------------------------ questions.tipe
        if (! $this->db->fieldExists('tipe', 'questions')) {
            $this->forge->addColumn('questions', [
                'tipe' => [
                    'type'       => 'ENUM',
                    'constraint' => ['pg', 'esai'],
                    'default'    => 'pg',
                    'after'      => 'bobot',
                ],
            ]);
        }

        // questions.kunci -> NULL-able (soal lama tetap terisi, esai NULL)
        $kolom = $this->db->getFieldData('questions');
        $kunci = null;
        foreach ($kolom as $c) {
            if ($c->name === 'kunci') {
                $kunci = $c;
                break;
            }
        }
        if ($kunci !== null && ! $kunci->nullable) {
            $this->forge->modifyColumn('questions', [
                'kunci' => ['type' => 'CHAR', 'constraint' => 1, 'null' => true],
            ]);
        }

        // ------------------------------------------------ answers (esai)
        if (! $this->db->fieldExists('jawaban_teks', 'answers')) {
            $this->forge->addColumn('answers', [
                'jawaban_teks' => ['type' => 'TEXT', 'null' => true, 'after' => 'jawaban'],
            ]);
        }
        if (! $this->db->fieldExists('nilai', 'answers')) {
            $this->forge->addColumn('answers', [
                'nilai' => ['type' => 'DECIMAL', 'constraint' => '5,2', 'null' => true, 'after' => 'jawaban_teks'],
            ]);
        }
        if (! $this->db->fieldExists('dinilai', 'answers')) {
            $this->forge->addColumn('answers', [
                'dinilai' => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 0, 'after' => 'nilai'],
            ]);
        }

        // ------------------------------------------------ attempts
        if (! $this->db->fieldExists('perlu_penilaian', 'attempts')) {
            $this->forge->addColumn('attempts', [
                'perlu_penilaian' => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 0, 'after' => 'skor'],
            ]);
        }

        // ------------------------------------------------ api_tokens
        if (! $this->db->tableExists('api_tokens')) {
            $this->forge->addField([
                'id'          => ['type' => 'INT', 'unsigned' => true, 'auto_increment' => true],
                'student_id'  => ['type' => 'INT', 'unsigned' => true],
                // sha256 hex dari token acak; plaintext TIDAK PERNAH disimpan
                'token_hash'  => ['type' => 'CHAR', 'constraint' => 64],
                'expires_at'  => ['type' => 'DATETIME', 'null' => true],
                'last_used_at' => ['type' => 'DATETIME', 'null' => true],
                'created_at'  => ['type' => 'DATETIME', 'null' => true],
                'updated_at'  => ['type' => 'DATETIME', 'null' => true],
            ]);
            $this->forge->addKey('id', true);
            $this->forge->addUniqueKey('token_hash');
            $this->forge->addKey('student_id');
            $this->forge->addForeignKey('student_id', 'students', 'id', 'CASCADE', 'CASCADE');
            $this->forge->createTable('api_tokens');
        }
    }

    public function down(): void
    {
        $this->forge->dropTable('api_tokens', true);
        $this->forge->dropColumn('attempts', 'perlu_penilaian');
        $this->forge->dropColumn('answers', ['jawaban_teks', 'nilai', 'dinilai']);
        $this->forge->dropColumn('questions', 'tipe');
        $this->forge->modifyColumn('questions', [
            'kunci' => ['type' => 'CHAR', 'constraint' => 1, 'null' => false],
        ]);
    }
}
