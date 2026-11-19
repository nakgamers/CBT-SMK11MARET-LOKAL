<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Tanda tangan (TTD) pengganti absen selfie + ruang ujian.
 *
 * Semua perubahan aditif:
 *  - exams.ruang (VARCHAR 50, NULL) — ruang ujian, dipakai kolom Ruang
 *    pada daftar hadir; kosong berarti memakai kelas sebagai fallback.
 *  - exams.absen_ttd (TINYINT 1, default 0) — siswa wajib tanda tangan
 *    sebelum boleh mulai, seperti absen_selfie tapi dengan coretan TTD.
 *  - tabel tanda_tangan — 1 TTD per siswa per ujian (upload ulang menimpa).
 *    File PNG-nya ada di disk (writable/uploads/ttd) lewat TtdStore;
 *    DB hanya menampung metadata + path, seperti tabel selfies.
 * Tabel selfies TIDAK diubah.
 */
class AddTtdDaftarHadir extends Migration
{
    public function up(): void
    {
        if (! $this->db->fieldExists('ruang', 'exams')) {
            $this->forge->addColumn('exams', [
                'ruang' => ['type' => 'VARCHAR', 'constraint' => 50, 'null' => true, 'after' => 'kelas'],
            ]);
        }
        if (! $this->db->fieldExists('absen_ttd', 'exams')) {
            $this->forge->addColumn('exams', [
                'absen_ttd' => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 0, 'after' => 'absen_selfie'],
            ]);
        }

        if (! $this->db->tableExists('tanda_tangan')) {
            $this->forge->addField([
                'id'         => ['type' => 'INT', 'unsigned' => true, 'auto_increment' => true],
                'exam_id'    => ['type' => 'INT', 'unsigned' => true],
                'student_id' => ['type' => 'INT', 'unsigned' => true],
                // path RELATIF terhadap writable/uploads/ttd (bukan blob!)
                'file_path'  => ['type' => 'VARCHAR', 'constraint' => 255],
                'file_size'  => ['type' => 'INT', 'unsigned' => true, 'default' => 0],
                'width'      => ['type' => 'SMALLINT', 'unsigned' => true, 'default' => 0],
                'height'     => ['type' => 'SMALLINT', 'unsigned' => true, 'default' => 0],
                'hash'       => ['type' => 'CHAR', 'constraint' => 64, 'null' => true],
                'ip'         => ['type' => 'VARCHAR', 'constraint' => 45, 'null' => true],
                'created_at' => ['type' => 'DATETIME', 'null' => true],
                'updated_at' => ['type' => 'DATETIME', 'null' => true],
            ]);
            $this->forge->addKey('id', true);
            // 1 siswa = 1 TTD per ujian (tanda tangan ulang menimpa, bukan menumpuk)
            $this->forge->addUniqueKey(['exam_id', 'student_id']);
            $this->forge->addKey('created_at');
            $this->forge->addForeignKey('exam_id', 'exams', 'id', 'CASCADE', 'CASCADE');
            $this->forge->addForeignKey('student_id', 'students', 'id', 'CASCADE', 'CASCADE');
            $this->forge->createTable('tanda_tangan');
        }
    }

    public function down(): void
    {
        $this->forge->dropTable('tanda_tangan', true);
        $this->forge->dropColumn('exams', ['ruang', 'absen_ttd']);
    }
}
