<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<title>Daftar Hadir — <?= esc($exam['nama']) ?></title>
<style>
  body { font-family: sans-serif; font-size: 11pt; color: #111; margin: 24px; }
  h1 { font-size: 15pt; text-align: center; margin: 0 0 4pt; text-transform: uppercase; }
  .info { text-align: center; margin: 0 0 14pt; }
  table { width: 100%; border-collapse: collapse; }
  th, td { border: 1px solid #111; padding: 5px 8px; text-align: left; vertical-align: middle; }
  th { background: #eee; text-align: center; }
  td.no, td.nis { text-align: center; }
  td.ttd img { max-width: 120px; max-height: 35px; display: block; }
  .no-print { margin-bottom: 16px; }
  @media print {
    .no-print { display: none; }
    body { margin: 0; }
    @page { size: A4 landscape; }
  }
</style>
</head>
<body>
<div class="no-print"><button onclick="window.print()">🖨 Cetak Daftar Hadir</button></div>
<h1>Daftar Hadir Peserta Ujian SAT</h1>
<p class="info">
  Tanggal: <?= esc($tanggal) ?><br>
  Mata Pelajaran: <?= esc($exam['bank_mapel'] ?? '-') ?><br>
  Kelas: <?= $kelas !== '' ? esc($kelas) : 'Semua kelas' ?> &nbsp;&nbsp; Ruang: <?= trim((string) ($exam['ruang'] ?? '')) !== '' ? esc($exam['ruang']) : '-' ?><br>
  <?= esc($exam['nama']) ?>
</p>
<table>
  <thead><tr>
    <th style="width:5%">No</th>
    <th style="width:16%">No Peserta</th>
    <th style="width:36%">Nama</th>
    <th style="width:15%">Ruang</th>
    <th style="width:28%">TTD</th>
  </tr></thead>
  <tbody>
  <?php foreach ($daftar as $i => $r): ?>
    <tr>
      <td class="no"><?= $i + 1 ?></td>
      <td class="nis"><?= esc($r['nis']) ?></td>
      <td><?= esc($r['nama']) ?></td>
      <td><?= trim((string) ($exam['ruang'] ?? '')) !== '' ? esc($exam['ruang']) : esc($r['kelas']) ?></td>
      <td class="ttd"><?php if (! empty($r['ttd_data'])): ?><img src="<?= $r['ttd_data'] ?>" alt="TTD"><?php endif ?></td>
    </tr>
  <?php endforeach ?>
  </tbody>
</table>
</body>
</html>
