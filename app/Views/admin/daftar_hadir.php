<?= $this->extend('layout/admin') ?>

<?= $this->section('content') ?>

<div class="page-head">
  <div>
    <h1>DAFTAR HADIR PESERTA UJIAN SAT</h1>
    <p class="muted mb0">
      <?= esc($exam['nama']) ?> &middot;
      Tanggal: <?= esc($tanggal) ?> &middot;
      Mata Pelajaran: <?= esc($exam['bank_mapel'] ?? '-') ?> &middot;
      Kelas: <?= $kelas !== '' ? esc($kelas) : 'Semua kelas' ?> &middot;
      Ruang: <?= trim((string) ($exam['ruang'] ?? '')) !== '' ? esc($exam['ruang']) : '-' ?>
    </p>
  </div>
  <div class="btn-row">
    <a class="btn btn-ghost btn-sm" href="<?= site_url('admin/ujian/hasil/' . $exam['id']) ?>">&larr; Hasil Ujian</a>
    <a class="btn btn-sm" href="<?= site_url('admin/ujian/daftar-hadir/' . $exam['id'] . '/excel' . ($kelas !== '' ? '?kelas=' . rawurlencode($kelas) : '')) ?>">&#11015; Export Excel</a>
    <a class="btn btn-sm" href="<?= site_url('admin/ujian/daftar-hadir/' . $exam['id'] . '/pdf' . ($kelas !== '' ? '?kelas=' . rawurlencode($kelas) : '')) ?>">&#11015; Export PDF</a>
    <a class="btn btn-ghost btn-sm" target="_blank" href="<?= site_url('admin/ujian/daftar-hadir/' . $exam['id'] . '/print' . ($kelas !== '' ? '?kelas=' . rawurlencode($kelas) : '')) ?>">&#128424; Print</a>
  </div>
</div>

<div class="card">
  <div class="card-head">
    <h2>Daftar Hadir</h2>
    <span class="small dim"><?= count($daftar) ?> peserta</span>
    <form method="get" action="<?= site_url('admin/ujian/daftar-hadir/' . $exam['id']) ?>" class="btn-row">
      <select name="kelas" aria-label="Pilih kelas untuk daftar hadir" onchange="this.form.submit()">
        <option value="">Semua kelas</option>
        <?php foreach ($daftarKelas as $k): ?>
          <option value="<?= esc($k, 'attr') ?>" <?= $k === $kelas ? 'selected' : '' ?>><?= esc($k) ?></option>
        <?php endforeach ?>
      </select>
    </form>
  </div>
  <?php if ($daftar === []): ?>
    <div class="empty">Belum ada siswa aktif pada kelas tersebut.</div>
  <?php else: ?>
    <div class="table-wrap">
      <table class="tbl">
        <thead><tr><th>No</th><th>No Peserta</th><th>Nama</th><th>Ruang</th><th>TTD</th></tr></thead>
        <tbody>
        <?php foreach ($daftar as $i => $r): ?>
          <tr>
            <td><?= $i + 1 ?></td>
            <td class="mono"><?= esc($r['nis']) ?></td>
            <td><b><?= esc($r['nama']) ?></b></td>
            <td><?= trim((string) ($exam['ruang'] ?? '')) !== '' ? esc($exam['ruang']) : esc($r['kelas']) ?></td>
            <td>
              <?php if (! empty($r['file_path']) && ! empty($r['ttd_id'])): ?>
                <img src="<?= site_url('admin/ujian/daftar-hadir/ttd/' . (int) $r['ttd_id']) ?>"
                     alt="Tanda tangan <?= esc($r['nama'], 'attr') ?>"
                     style="max-width:120px;max-height:35px;background:#fff">
              <?php else: ?>
                <span class="dim">-</span>
              <?php endif ?>
            </td>
          </tr>
        <?php endforeach ?>
        </tbody>
      </table>
    </div>
  <?php endif ?>
</div>

<?= $this->endSection() ?>
