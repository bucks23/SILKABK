<?php

namespace App\Exports;

use App\Models\Patient;
use App\Models\Payment;
use App\Models\Registration;
use App\Models\Schedule;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Shuchkin\SimpleXLSXGen;

/**
 * Ekspor laporan kunjungan pasien ke Excel (.xlsx) mengikuti template
 * "(2026) DATA PASIEN & KUNJUNGAN" milik UPTD BLKABK.
 *
 * Sheet:
 *  1. DATA PASIEN KUNJUNGAN  — satu baris per kunjungan (jadwal), ringkasan di kolom A–B,
 *                              subtotal tunai/QRIS/piutang dan rentang usia di bawah.
 *  2. DATA PASIEN BULANAN    — daftar pasien yang berkunjung pada periode.
 *  3. DAFTAR RM              — master nomor rekam medis + daftar kode unit terapis.
 */
class LaporanKunjunganExport
{
    /** Kode unit layanan (kolom "Jenis Pelayanan" pada template). TW ditambahkan untuk Terapi Wicara. */
    public const UNIT = [
        'FT' => 'FT',
        'SI' => 'SI',
        'BT' => 'BT',
        'OT' => 'OT',
        'TW' => 'TW',
        'P'  => 'PSIKOLOG',
        'S'  => 'SKRINING',
        'D'  => 'DOKTER',
        'KI' => 'KONSUL INTERNAL (GIZI/APT)',
        'KL' => 'KONSUL LAINNYA',
    ];

    private const BULAN = [1 => 'JANUARI', 'FEBRUARI', 'MARET', 'APRIL', 'MEI', 'JUNI', 'JULI',
        'AGUSTUS', 'SEPTEMBER', 'OKTOBER', 'NOVEMBER', 'DESEMBER'];

    private const HEAD  = 'bgcolor="#D9E1F2" border="thin"';
    private const CELL  = 'border="thin"';
    private const MONEY = 'border="thin" nf="#,##0"';
    private const DATE  = 'border="thin" nf="dd/mm/yyyy"';

    private Carbon $from;
    private Carbon $to;

    /** @var array<int,array{unit:string,no:int,name:string}> kode unit per tenaga (key: "tipe:id") */
    private array $kodeTenaga = [];

    public function __construct(string $from, string $to)
    {
        $this->from = Carbon::parse($from)->startOfDay();
        $this->to   = Carbon::parse($to)->endOfDay();
    }

    public function filename(): string
    {
        return 'DATA PASIEN & KUNJUNGAN ' . $this->labelPeriode() . '.xlsx';
    }

    public function build(): SimpleXLSXGen
    {
        $kunjungan = $this->kunjungan();

        $xlsx = new SimpleXLSXGen();
        $xlsx->setDefaultFont('Calibri')->setDefaultFontSize(10)->setTitle($this->filename());

        $this->sheetKunjungan($xlsx, $kunjungan);
        $this->sheetPasienBulanan($xlsx, $kunjungan);
        $this->sheetDaftarRm($xlsx);

        return $xlsx;
    }

    // ─── Data ────────────────────────────────────────────────────

    /** Kunjungan = jadwal berpasien (bukan slot kosong / dibatalkan) dalam periode. */
    private function kunjungan(): Collection
    {
        $jadwal = Schedule::with(['patient', 'therapist.therapyType', 'doctor', 'psychologist', 'therapyType'])
            ->whereNotNull('patient_id')
            ->whereNotIn('status', ['cancelled', 'available'])
            ->whereBetween('schedule_date', [$this->from->toDateString(), $this->to->toDateString()])
            ->orderBy('schedule_date')
            ->orderBy('start_time')
            ->get();

        $pembayaran = Payment::whereIn('schedule_id', $jadwal->pluck('id'))->get()->keyBy('schedule_id');
        $pendaftaran = Registration::whereIn('schedule_id', $jadwal->pluck('id'))->get()->keyBy('schedule_id');

        // Jadwal pertama tiap pasien (untuk menentukan pasien Baru / Lama)
        $jadwalPertama = Schedule::whereIn('patient_id', $jadwal->pluck('patient_id')->unique())
            ->whereNotIn('status', ['cancelled', 'available'])
            ->orderBy('schedule_date')->orderBy('start_time')->orderBy('id')
            ->get(['id', 'patient_id'])
            ->unique('patient_id')
            ->pluck('id', 'patient_id');

        return $jadwal->map(function (Schedule $s) use ($pembayaran, $pendaftaran, $jadwalPertama) {
            $unit = $this->kodeUnit($s);
            [$kodeTenaga, $namaTenaga] = $this->tenaga($s, $unit);
            $bayar = $pembayaran->get($s->id);
            $reg   = $pendaftaran->get($s->id);

            $baru = $reg
                ? $reg->patient_type === 'new'
                : ($jadwalPertama[$s->patient_id] ?? null) === $s->id;

            return (object) [
                'tanggal'     => $s->schedule_date instanceof Carbon ? $s->schedule_date : Carbon::parse($s->schedule_date),
                'pasien'      => $s->patient,
                'unit'        => $unit,
                'kode_tenaga' => $kodeTenaga,
                'nama_tenaga' => $namaTenaga,
                'no_skrd'     => $bayar?->payment_code,
                'tunai'       => $bayar && $bayar->status === 'paid' && $bayar->payment_method !== 'Transfer' ? (float) $bayar->amount : null,
                'qris'        => $bayar && $bayar->status === 'paid' && $bayar->payment_method === 'Transfer' ? (float) $bayar->amount : null,
                'piutang'     => $bayar && $bayar->status !== 'paid' ? (float) $bayar->amount : null,
                'baru'        => $baru,
                'layanan'     => $s->therapyType?->name,
                'ket'         => $s->status === 'done' ? 'Selesai' : 'Terjadwal',
            ];
        });
    }

    private function kodeUnit(Schedule $s): string
    {
        if ($s->professional_type === 'dokter') {
            return 'D';
        }
        if ($s->professional_type === 'psikolog') {
            return 'P';
        }

        $nama = strtolower($s->therapyType?->name ?? $s->therapist?->therapyType?->name ?? '');

        return match (true) {
            str_contains($nama, 'fisio')                                     => 'FT',
            str_contains($nama, 'sensori') || str_contains($nama, 'integrasi') => 'SI',
            str_contains($nama, 'perilaku') || str_contains($nama, 'aba')     => 'BT',
            str_contains($nama, 'okupasi')                                   => 'OT',
            str_contains($nama, 'wicara')                                    => 'TW',
            str_contains($nama, 'psiko') || str_contains($nama, 'iq')         => 'P',
            str_contains($nama, 'skrining')                                  => 'S',
            str_contains($nama, 'dokter')                                    => 'D',
            str_contains($nama, 'gizi') || str_contains($nama, 'apotek')      => 'KI',
            default                                                         => 'KL',
        };
    }

    /** Kode unit tenaga (mis. SI1) dan namanya. Nomor diberikan berurutan per unit. */
    private function tenaga(Schedule $s, string $unit): array
    {
        [$key, $nama] = match ($s->professional_type) {
            'dokter'   => ['dokter:' . $s->doctor_id, $s->doctor?->name],
            'psikolog' => ['psikolog:' . $s->psychologist_id, $s->psychologist?->nama],
            default    => ['terapis:' . $s->therapist_id, $s->therapist?->name],
        };

        if (! $nama) {
            return ['', ''];
        }

        // Kode dibuat per unit: satu tenaga bisa punya kode di beberapa unit (mis. BT1 dan OT2)
        $key = $unit . '|' . $key;

        if (! isset($this->kodeTenaga[$key])) {
            $no = count(array_filter($this->kodeTenaga, fn ($t) => $t['unit'] === $unit)) + 1;
            $this->kodeTenaga[$key] = ['unit' => $unit, 'no' => $no, 'name' => $nama];
        }

        return [$unit . $this->kodeTenaga[$key]['no'], $nama];
    }

    /** Usia ala template: tahun + bulan/10^digit (5 th 3 bln = 5,3; 5 th 11 bln = 5,11). */
    private function usia(?Carbon $lahir, Carbon $tanggal): array
    {
        if (! $lahir) {
            return [null, null, null];
        }

        $diff  = $lahir->diff($tanggal);
        $tahun = $diff->y;
        $bulan = $diff->m;
        $nilai = $tahun + $bulan / (10 ** strlen((string) $bulan));

        return [$tahun, $bulan, round($nilai, 2)];
    }

    /** Kelompok rentang usia sesuai rumus template (K–O). */
    private function rentang(?float $usia): array
    {
        if ($usia === null) {
            return [0, 0, 0, 0, 0];
        }

        return [
            (int) ($usia >= 0.1 && $usia <= 1),
            (int) ($usia > 1 && $usia <= 3),
            (int) ($usia > 3 && $usia < 6),
            (int) ($usia >= 6 && $usia <= 10),
            (int) ($usia > 10),
        ];
    }

    // ─── Sheet 1: DATA PASIEN KUNJUNGAN ──────────────────────────

    private function sheetKunjungan(SimpleXLSXGen $xlsx, Collection $kunjungan): void
    {
        $unitKeys = array_keys(self::UNIT);
        $h = fn ($v) => '<style ' . self::HEAD . '><b><center><middle><wraptext>' . $v . '</wraptext></middle></center></b></style>';

        // Baris 1–2: judul kolom (sesuai template, + kolom TW)
        $row1 = ['', '', $h('No'), $h('TANGGAL'), $h('No. RM'), $h('NAMA PASIEN'), $h('TGL LHR'),
            $h('USIA'), '', '', '', '', '', '', '',
            $h('JENIS KELAMIN'), $h('NO SKRD'), $h('TARIF'), $h('QRIS'), $h("PIUTANG\n(BAZNAS)"),
            $h('UNIT'), $h('KODE UNIT'), $h('Jenis Pelayanan')];
        $row1 = array_merge($row1, array_fill(0, count($unitKeys) - 1, ''),
            [$h('KODE UNIT TERAPIS'), $h('Nama Terapis'), $h('Ket'), '']);

        $row2 = ['<b>Dicetak</b>', $this->tanggalCetak(), '', '', '', '', '',
            $h('TAHUN'), $h('BULAN'), $h('USIA PASIEN'), $h('0-1'), $h('1-3'), $h('3-5'), $h('6-10'), $h('>10'),
            '', '', '', '', '', '', ''];
        foreach (self::UNIT as $label) {
            $row2[] = $h($label);
        }
        $row2 = array_merge($row2, ['', '', $h('Pasien Baru / Lama'), $h('Ket Tambahan')]);

        // Baris data
        $rows  = [$row1, $row2];
        $total = ['unit' => array_fill_keys($unitKeys, 0), 'L' => 0, 'P' => 0, 'usia' => [0, 0, 0, 0, 0],
            'B' => 0, 'Lm' => 0, 'tunai' => 0, 'qris' => 0, 'piutang' => 0];
        $c = fn ($v) => '<style ' . self::CELL . '>' . $v . '</style>';
        $cc = fn ($v) => '<style ' . self::CELL . '><center>' . $v . '</center></style>';

        foreach ($kunjungan->values() as $i => $k) {
            $p = $k->pasien;
            $lahir = $p?->birth_date ? Carbon::parse($p->birth_date) : null;
            [$th, $bln, $usia] = $this->usia($lahir, $k->tanggal);
            $rentang = $this->rentang($usia);
            $jk = $p?->gender;

            $total['unit'][$k->unit]++;
            if (in_array($jk, ['L', 'P'], true)) {
                $total[$jk]++;
            }
            foreach ($rentang as $j => $v) {
                $total['usia'][$j] += $v;
            }
            $k->baru ? $total['B']++ : $total['Lm']++;
            $total['tunai']   += $k->tunai ?? 0;
            $total['qris']    += $k->qris ?? 0;
            $total['piutang'] += $k->piutang ?? 0;

            $row = ['', '', $cc($i + 1),
                $this->selTanggal($k->tanggal),
                $cc($p?->medical_record_number), $c($p?->name),
                $lahir ? $this->selTanggal($lahir) : $c(''),
                $cc($th), $cc($bln), $cc($usia),
                ...array_map($cc, $rentang),
                $cc($jk), $cc($k->no_skrd),
                $k->tunai !== null ? '<style ' . self::MONEY . '>' . $k->tunai . '</style>' : $c(''),
                $k->qris !== null ? '<style ' . self::MONEY . '>' . $k->qris . '</style>' : $c(''),
                $k->piutang !== null ? '<style ' . self::MONEY . '>' . $k->piutang . '</style>' : $c(''),
                $cc($k->unit), $cc(preg_replace('/^\D+/', '', $k->kode_tenaga))];
            foreach ($unitKeys as $u) {
                $row[] = $cc($u === $k->unit ? $u : '');
            }
            $row = array_merge($row, [$cc($k->kode_tenaga), $c($k->nama_tenaga), $cc($k->baru ? 'B' : 'L'), $c($k->ket)]);
            $rows[] = $row;
        }

        // Ringkasan kiri (kolom A–B) mulai baris 3
        $ringkasan = [['<b>JENIS PELAYANAN</b>', '']];
        foreach (self::UNIT as $u => $label) {
            $ringkasan[] = [$u === $label ? $u : ($u === 'KI' ? 'KONSUL INT.(GZ/APT)' : $label), $total['unit'][$u]];
        }
        $ringkasan[] = ['<b>TOTAL</b>', '<b>' . array_sum($total['unit']) . '</b>'];
        $ringkasan[] = ['', ''];
        $ringkasan[] = ['<b>JENIS KELAMIN</b>', ''];
        $ringkasan[] = ['LAKI-LAKI', $total['L']];
        $ringkasan[] = ['PEREMPUAN', $total['P']];
        $ringkasan[] = ['<b>TOTAL</b>', '<b>' . ($total['L'] + $total['P']) . '</b>'];
        $ringkasan[] = ['', ''];
        $ringkasan[] = ['<b>RENTANG UMUR</b>', ''];
        foreach (['0-1', '1-3', '3-5', '6-10', '>10'] as $j => $label) {
            $ringkasan[] = [$label, $total['usia'][$j]];
        }
        $ringkasan[] = ['<b>TOTAL</b>', '<b>' . array_sum($total['usia']) . '</b>'];
        $ringkasan[] = ['', ''];
        $ringkasan[] = ['<b>TOTAL KONSUL</b>', ''];
        $ringkasan[] = ['BARU', $total['B']];
        $ringkasan[] = ['LAMA', $total['Lm']];

        $lebar = count($row1);
        while (count($rows) - 2 < count($ringkasan)) {
            $rows[] = array_fill(0, $lebar, '');
        }
        foreach ($ringkasan as $j => [$label, $nilai]) {
            $rows[$j + 2][0] = $label;
            $rows[$j + 2][1] = $nilai;
        }

        // Footer: subtotal, total, rentang usia
        $colR = 17; // indeks kolom R (TUNAI/TARIF)
        $sub = array_fill(0, $lebar, '');
        $sub[5] = '<b>SUB TOTAL</b>';
        $sub[$colR]     = '<style ' . self::MONEY . '><b>' . $total['tunai'] . '</b></style>';
        $sub[$colR + 1] = '<style ' . self::MONEY . '><b>' . $total['qris'] . '</b></style>';
        $sub[$colR + 2] = '<style ' . self::MONEY . '><b>' . $total['piutang'] . '</b></style>';
        $rows[] = $sub;

        $tot = array_fill(0, $lebar, '');
        $tot[0] = '<b>' . $kunjungan->pluck('tanggal')->map->toDateString()->unique()->count() . ' HARI EFEKTIF</b>';
        $tot[5] = '<b>TOTAL</b>';
        $tot[$colR + 3] = '<style ' . self::MONEY . '><b>' . ($total['tunai'] + $total['qris']) . '</b></style>';
        $rows[] = $tot;

        $usiaRow = array_fill(0, $lebar, '');
        $usiaRow[5] = '<b>RENTANG USIA</b>';
        foreach ($total['usia'] as $j => $v) {
            $usiaRow[10 + $j] = '<b><center>' . $v . '</center></b>';
        }
        $rows[] = $usiaRow;

        $xlsx->addSheet($rows, $this->namaSheetKunjungan());

        // Merge judul (mengikuti template)
        $col = fn (int $i) => $this->kolom($i);
        foreach ([2, 3, 4, 5, 6, 15, 16, 17, 18, 19, 20, 21] as $i) {
            $xlsx->mergeCells($col($i) . '1:' . $col($i) . '2');
        }
        $xlsx->mergeCells('H1:O1');
        $jpAwal = 22;
        $jpAkhir = $jpAwal + count($unitKeys) - 1;
        $xlsx->mergeCells($col($jpAwal) . '1:' . $col($jpAkhir) . '1');
        $xlsx->mergeCells($col($jpAkhir + 1) . '1:' . $col($jpAkhir + 1) . '2');
        $xlsx->mergeCells($col($jpAkhir + 2) . '1:' . $col($jpAkhir + 2) . '2');
        $xlsx->mergeCells($col($jpAkhir + 3) . '1:' . $col($jpAkhir + 4) . '1');

        $xlsx->setColWidth(1, 22)->setColWidth(2, 12)->setColWidth(3, 5)->setColWidth(4, 11)
            ->setColWidth(5, 9)->setColWidth(6, 28)->setColWidth(7, 11)
            ->setColWidth($jpAkhir + 3, 26);
        $xlsx->freezePanes('G3');
    }

    // ─── Sheet 2: DATA PASIEN BULANAN ────────────────────────────

    private function sheetPasienBulanan(SimpleXLSXGen $xlsx, Collection $kunjungan): void
    {
        $h = fn ($v) => '<style ' . self::HEAD . '><b><center><middle><wraptext>' . $v . '</wraptext></middle></center></b></style>';
        $c = fn ($v) => '<style ' . self::CELL . '>' . $v . '</style>';

        $rows = [
            ['<b>DAFTAR NAMA PASIEN BALAI</b>'],
            ['<b>' . strtoupper($this->labelPeriode()) . '</b>'],
            [],
            [$h('NO'), $h('NO BPJS'), $h('TANGGAL'), $h('NO REKAM MEDIK'), $h('NAMA PASIEN'), $h('TGL LAHIR'),
                $h('JENIS KELAMIN'), $h('NAMA ORANG TUA'), $h('NIK'), $h('PEKERJAAN ORTU'), $h('DIAGNOSA'),
                $h('JENIS PELAYANAN'), $h('KET  PASIEN BARU / LAMA')],
        ];

        $perPasien = $kunjungan->filter(fn ($k) => $k->pasien)->groupBy(fn ($k) => $k->pasien->id);
        $no = 0;
        foreach ($perPasien as $items) {
            $p = $items->first()->pasien->loadMissing('guardian');
            $rows[] = [
                $c(++$no), $c(''),
                $this->selTanggal($items->first()->tanggal),
                $c($p->medical_record_number), $c($p->name),
                $p->birth_date ? $this->selTanggal(Carbon::parse($p->birth_date)) : $c(''),
                $c($p->gender === 'P' ? 'Perempuan' : 'Laki-laki'),
                $c($p->guardian?->name), $c($p->nik), $c(''), $c($p->diagnosis),
                $c($items->pluck('layanan')->filter()->unique()->implode(', ')),
                $c($items->contains('baru', true) ? 'Baru' : 'Lama'),
            ];
        }

        $xlsx->addSheet($rows, 'DATA PASIEN BULANAN');
        $xlsx->setColWidth(1, 5)->setColWidth(2, 12)->setColWidth(3, 11)->setColWidth(4, 16)
            ->setColWidth(5, 28)->setColWidth(6, 11)->setColWidth(7, 13)->setColWidth(8, 24)
            ->setColWidth(9, 18)->setColWidth(10, 16)->setColWidth(11, 30)->setColWidth(12, 32)->setColWidth(13, 14);
    }

    // ─── Sheet 3: DAFTAR RM ──────────────────────────────────────

    private function sheetDaftarRm(SimpleXLSXGen $xlsx): void
    {
        $h = fn ($v) => '<style ' . self::HEAD . '><b><center>' . $v . '</center></b></style>';
        $c = fn ($v) => '<style ' . self::CELL . '>' . $v . '</style>';

        $rows = [[$h('No. RM'), $h('NAMA PASIEN'), $h('TGL LAHIR PASIEN'), $h('JENIS KELAMIN'), $h('STATUS'),
            '', $h('UNIT'), $h('NAMA TERAPIS')]];

        $pasien = Patient::orderBy('medical_record_number')->get();
        $tenaga = array_values($this->kodeTenaga);
        usort($tenaga, fn ($a, $b) => [$a['unit'], $a['no']] <=> [$b['unit'], $b['no']]);

        $n = max($pasien->count(), count($tenaga));
        for ($i = 0; $i < $n; $i++) {
            $p = $pasien[$i] ?? null;
            $t = $tenaga[$i] ?? null;
            $rows[] = [
                $p ? $c($p->medical_record_number) : '',
                $p ? $c($p->name) : '',
                $p && $p->birth_date ? $this->selTanggal(Carbon::parse($p->birth_date)) : ($p ? $c('') : ''),
                $p ? $c($p->gender) : '',
                $p ? $c($p->is_active ? 'Aktif' : 'Nonaktif') : '',
                '',
                $t ? $c($t['unit'] . $t['no']) : '',
                $t ? $c($t['name']) : '',
            ];
        }

        $xlsx->addSheet($rows, 'DAFTAR RM');
        $xlsx->setColWidth(1, 18)->setColWidth(2, 30)->setColWidth(3, 16)->setColWidth(4, 14)
            ->setColWidth(5, 10)->setColWidth(7, 8)->setColWidth(8, 28);
    }

    // ─── Helpers ─────────────────────────────────────────────────

    private function namaSheetKunjungan(): string
    {
        return $this->satuBulan()
            ? 'DATA PASIEN KUNJUNGAN ' . $this->from->month . ' - ' . $this->from->year
            : 'DATA PASIEN KUNJUNGAN';
    }

    private function labelPeriode(): string
    {
        return $this->satuBulan()
            ? 'BULAN ' . self::BULAN[$this->from->month] . ' ' . $this->from->year
            : $this->from->format('d-m-Y') . ' sd ' . $this->to->format('d-m-Y');
    }

    private function satuBulan(): bool
    {
        return $this->from->isSameMonth($this->to)
            && $this->from->day === 1
            && $this->to->isSameDay($this->to->copy()->endOfMonth());
    }

    /** Sel tanggal: angka seri Excel + format dd/mm/yyyy (agar terbaca sebagai tanggal). */
    private function selTanggal(Carbon $tanggal): string
    {
        $serial = (int) Carbon::create(1899, 12, 30)->startOfDay()->diffInDays($tanggal->copy()->startOfDay());

        return '<style ' . self::DATE . '>' . $serial . '</style>';
    }

    private function tanggalCetak(): string
    {
        return now()->format('d/m/Y H:i');
    }

    /** Indeks kolom 0-basis → huruf (0 = A). */
    private function kolom(int $i): string
    {
        $s = '';
        for ($i++; $i > 0; $i = intdiv($i - 1, 26)) {
            $s = chr(65 + ($i - 1) % 26) . $s;
        }

        return $s;
    }
}
