<?php

declare(strict_types=1);

session_start();

$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);

$allowedStatuses  = ['Semua', 'Open', 'Diproses', 'Selesai'];
$allowedPrioritas = ['Semua', 'Rendah', 'Sedang', 'Tinggi'];

$statusFilter    = in_array($_GET['status'] ?? '', $allowedStatuses, true) ? $_GET['status'] : 'Semua';
$prioritasFilter = in_array($_GET['prioritas'] ?? '', $allowedPrioritas, true) ? $_GET['prioritas'] : 'Semua';
$keyword         = trim((string) ($_GET['q'] ?? ''));

$repoPath        = __DIR__ . '/../src/ticket_repository.php';
$filteredTickets = [];
$dbError         = null;
$stats           = [
    'total'    => 0,
    'Open'     => 0,
    'Diproses' => 0,
    'Selesai'  => 0,
];

if (file_exists($repoPath)) {
    try {
        require_once $repoPath;
        if (function_exists('getTicketStats')) {
            $rawStats = getTicketStats();
            $stats = [
                'total'    => (int) ($rawStats['total'] ?? 0),
                'Open'     => (int) ($rawStats['open_count'] ?? 0),
                'Diproses' => (int) ($rawStats['diproses_count'] ?? 0),
                'Selesai'  => (int) ($rawStats['selesai_count'] ?? 0),
            ];
        }
        if (function_exists('getAllTickets')) {
            $filteredTickets = getAllTickets($statusFilter, $prioritasFilter, $keyword);
        }
    } catch (Throwable $e) {
        http_response_code(500);
        $dbError = 'Gagal terhubung ke database. Pastikan layanan database aktif dan konfigurasi .env sudah benar.';
    }
} else {
    http_response_code(500);
    $dbError = 'File repository tiket tidak ditemukan.';
}

function e(?string $val): string
{
    return htmlspecialchars((string) $val, ENT_QUOTES, 'UTF-8');
}

function formatTanggalIndo(?string $raw): string
{
    if (!$raw) {
        return '-';
    }
    $ts = strtotime($raw);
    if ($ts === false) {
        return $raw;
    }
    $bulan = [
        1 => 'Jan', 2 => 'Feb', 3 => 'Mar', 4 => 'Apr',
        5 => 'Mei', 6 => 'Jun', 7 => 'Jul', 8 => 'Agu',
        9 => 'Sep', 10 => 'Okt', 11 => 'Nov', 12 => 'Des',
    ];
    $m = (int) date('n', $ts);
    return date('j', $ts) . ' ' . ($bulan[$m] ?? date('M', $ts)) . ' ' . date('Y', $ts);
}

function badgeStatusClass(string $status): string
{
    return match ($status) {
        'Open'     => 'badge-open',
        'Diproses' => 'badge-diproses',
        'Selesai'  => 'badge-selesai',
        default    => 'badge-neutral',
    };
}

function badgePrioritasClass(string $prioritas): string
{
    return match ($prioritas) {
        'Tinggi' => 'badge-tinggi',
        'Sedang' => 'badge-sedang',
        'Rendah' => 'badge-rendah',
        default  => 'badge-neutral',
    };
}

function buildFilterUrl(string $status, string $prioritas, string $q): string
{
    $params = [];
    if ($status !== 'Semua') {
        $params['status'] = $status;
    }
    if ($prioritas !== 'Semua') {
        $params['prioritas'] = $prioritas;
    }
    if ($q !== '') {
        $params['q'] = $q;
    }
    return 'index.php' . ($params ? '?' . http_build_query($params) : '');
}

$hasActiveFilter = ($statusFilter !== 'Semua' || $prioritasFilter !== 'Semua' || $keyword !== '');
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>SIMPELFAS — Daftar Tiket Fasilitas</title>
    <script>
        (function () {
            try {
                if (localStorage.getItem('simpelfas-theme') === 'dark') {
                    document.documentElement.setAttribute('data-theme', 'dark');
                }
            } catch (err) {}
        })();
    </script>
    <link rel="stylesheet" href="assets/style.css">
</head>
<body>
    <header class="site-header">
        <div class="container header-inner">
            <div class="brand">
                <span class="brand-mark" aria-hidden="true">SF</span>
                <div>
                    <h1 class="brand-title">SIMPELFAS</h1>
                    <p class="brand-tagline">Sistem Informasi Pelaporan Fasilitas</p>
                </div>
            </div>

            <div class="header-actions">
                <button type="button" id="themeToggle" class="btn btn-secondary" aria-label="Ganti tema tampilan">
                    <svg class="icon icon-moon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79z"/>
                    </svg>
                    <svg class="icon icon-sun" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <circle cx="12" cy="12" r="5"/>
                        <line x1="12" y1="1" x2="12" y2="3"/>
                        <line x1="12" y1="21" x2="12" y2="23"/>
                        <line x1="4.22" y1="4.22" x2="5.64" y2="5.64"/>
                        <line x1="18.36" y1="18.36" x2="19.78" y2="19.78"/>
                        <line x1="1" y1="12" x2="3" y2="12"/>
                        <line x1="21" y1="12" x2="23" y2="12"/>
                        <line x1="4.22" y1="19.78" x2="5.64" y2="18.36"/>
                        <line x1="18.36" y1="5.64" x2="19.78" y2="4.22"/>
                    </svg>
                    <span class="theme-label">Mode Gelap</span>
                </button>
                <a href="create.php" class="btn btn-primary">
                    <svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <line x1="12" y1="5" x2="12" y2="19"/>
                        <line x1="5" y1="12" x2="19" y2="12"/>
                    </svg>
                    <span>Buat Tiket</span>
                </a>
            </div>
        </div>
    </header>

    <main class="container main-content">
        <?php if (is_array($flash) && !empty($flash['message'])): ?>
            <?php
                $flashType = match ($flash['type'] ?? 'info') {
                    'success' => 'alert-success',
                    'error'   => 'alert-error',
                    default   => 'alert-info',
                };
            ?>
            <div class="alert-banner <?= $flashType ?>" role="status">
                <span><?= e((string) $flash['message']) ?></span>
            </div>
        <?php endif; ?>

        <?php if ($dbError !== null): ?>
            <div class="alert-banner alert-error" role="alert">
                <span><?= e($dbError) ?></span>
            </div>
        <?php endif; ?>

        <section class="stats-grid" aria-label="Ringkasan status tiket">
            <article class="stat-card">
                <span class="stat-label">Total Tiket</span>
                <strong class="stat-value"><?= (int) $stats['total'] ?></strong>
            </article>
            <article class="stat-card stat-open">
                <span class="stat-label"><span class="status-dot dot-open" aria-hidden="true"></span>Open</span>
                <strong class="stat-value"><?= (int) $stats['Open'] ?></strong>
            </article>
            <article class="stat-card stat-diproses">
                <span class="stat-label"><span class="status-dot dot-diproses" aria-hidden="true"></span>Diproses</span>
                <strong class="stat-value"><?= (int) $stats['Diproses'] ?></strong>
            </article>
            <article class="stat-card stat-selesai">
                <span class="stat-label"><span class="status-dot dot-selesai" aria-hidden="true"></span>Selesai</span>
                <strong class="stat-value"><?= (int) $stats['Selesai'] ?></strong>
            </article>
        </section>

        <section class="surface filter-bar" aria-label="Filter daftar tiket">
            <nav class="status-tabs" aria-label="Filter status">
                <?php foreach ($allowedStatuses as $st): ?>
                    <?php $isActive = ($statusFilter === $st); ?>
                    <a
                        href="<?= e(buildFilterUrl($st, $prioritasFilter, $keyword)) ?>"
                        class="status-tab<?= $isActive ? ' is-active' : '' ?>"
                        <?= $isActive ? 'aria-current="page"' : '' ?>
                    >
                        <?= e($st) ?>
                    </a>
                <?php endforeach; ?>
            </nav>

            <form method="GET" action="index.php" class="search-form">
                <?php if ($statusFilter !== 'Semua'): ?>
                    <input type="hidden" name="status" value="<?= e($statusFilter) ?>">
                <?php endif; ?>

                <div class="field-group">
                    <label for="q" class="sr-only">Cari judul, lokasi, atau kategori</label>
                    <input
                        type="search"
                        id="q"
                        name="q"
                        value="<?= e($keyword) ?>"
                        placeholder="Cari judul, lokasi, atau kategori..."
                        class="input-control"
                    >
                </div>

                <div class="field-group">
                    <label for="prioritas" class="sr-only">Filter prioritas</label>
                    <select id="prioritas" name="prioritas" class="select-control" onchange="this.form.submit()">
                        <?php foreach ($allowedPrioritas as $pr): ?>
                            <option value="<?= e($pr) ?>" <?= $prioritasFilter === $pr ? 'selected' : '' ?>>
                                <?= $pr === 'Semua' ? 'Semua Prioritas' : 'Prioritas: ' . e($pr) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-actions">
                    <button type="submit" class="btn btn-secondary">Cari</button>
                    <?php if ($hasActiveFilter): ?>
                        <a href="index.php" class="btn btn-ghost">Reset</a>
                    <?php endif; ?>
                </div>
            </form>
        </section>

        <section class="surface ticket-section" aria-label="Daftar tiket">
            <div class="section-header">
                <h2 class="section-title">Daftar Tiket</h2>
                <span class="section-meta"><?= count($filteredTickets) ?> dari <?= (int) $stats['total'] ?> tiket</span>
            </div>

            <?php if ($dbError !== null): ?>
                <div class="empty-state">
                    <p class="empty-title">Data tiket tidak dapat dimuat.</p>
                    <p class="empty-desc">Periksa koneksi database lalu muat ulang halaman ini.</p>
                </div>
            <?php elseif ((int) $stats['total'] === 0): ?>
                <div class="empty-state">
                    <p class="empty-title">Belum ada tiket yang tercatat.</p>
                    <p class="empty-desc">Mulai laporkan kendala fasilitas agar dapat segera ditindaklanjuti.</p>
                    <a href="create.php" class="btn btn-primary">Buat Tiket Pertama</a>
                </div>
            <?php elseif (empty($filteredTickets)): ?>
                <div class="empty-state">
                    <p class="empty-title">Tidak ada tiket yang cocok.</p>
                    <p class="empty-desc">Ubah kata kunci pencarian atau pilih status lain.</p>
                    <a href="index.php" class="btn btn-secondary">Reset Filter</a>
                </div>
            <?php else: ?>
                <div class="table-wrap">
                    <table class="ticket-table">
                        <thead>
                            <tr>
                                <th scope="col">Judul</th>
                                <th scope="col">Lokasi</th>
                                <th scope="col">Prioritas</th>
                                <th scope="col">Status</th>
                                <th scope="col" class="col-center">Lampiran</th>
                                <th scope="col">Tanggal</th>
                                <th scope="col" class="col-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($filteredTickets as $ticket): ?>
                                <?php
                                    $id         = (int) ($ticket['id'] ?? 0);
                                    $hasFile    = !empty($ticket['lampiran']);
                                    $rawTanggal = $ticket['tanggal'] ?? ($ticket['created_at'] ?? null);
                                ?>
                                <tr>
                                    <td data-label="Judul" class="cell-title">
                                        <span class="ticket-title"><?= e($ticket['judul'] ?? '') ?></span>
                                    </td>
                                    <td data-label="Lokasi" class="cell-muted">
                                        <?= e($ticket['lokasi'] ?? '') ?>
                                    </td>
                                    <td data-label="Prioritas">
                                        <span class="badge <?= badgePrioritasClass((string) ($ticket['prioritas'] ?? '')) ?>">
                                            <?= e($ticket['prioritas'] ?? '') ?>
                                        </span>
                                    </td>
                                    <td data-label="Status">
                                        <span class="badge <?= badgeStatusClass((string) ($ticket['status'] ?? '')) ?>">
                                            <?= e($ticket['status'] ?? '') ?>
                                        </span>
                                    </td>
                                    <td data-label="Lampiran" class="col-center">
                                        <?php if ($hasFile): ?>
                                            <span class="attachment-icon" title="Memiliki lampiran">
                                                <svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-label="Ada lampiran">
                                                    <path d="M21.44 11.05l-9.19 9.19a6 6 0 0 1-8.49-8.49l9.19-9.19a4 4 0 0 1 5.66 5.66l-9.2 9.19a2 2 0 0 1-2.83-2.83l8.49-8.48"/>
                                                </svg>
                                            </span>
                                        <?php else: ?>
                                            <span class="text-muted" aria-hidden="true">-</span>
                                        <?php endif; ?>
                                    </td>
                                    <td data-label="Tanggal" class="cell-date">
                                        <?= e(formatTanggalIndo($rawTanggal)) ?>
                                    </td>
                                    <td data-label="Aksi" class="col-right">
                                        <a href="detail.php?id=<?= $id ?>" class="link-detail">Lihat</a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </section>
    </main>

    <script>
        (function () {
            var btn = document.getElementById('themeToggle');
            if (!btn) return;
            var label = btn.querySelector('.theme-label');

            function syncLabel() {
                var isDark = document.documentElement.getAttribute('data-theme') === 'dark';
                if (label) {
                    label.textContent = isDark ? 'Mode Terang' : 'Mode Gelap';
                }
                btn.setAttribute('aria-pressed', isDark ? 'true' : 'false');
            }

            syncLabel();

            btn.addEventListener('click', function () {
                var isDark = document.documentElement.getAttribute('data-theme') === 'dark';
                if (isDark) {
                    document.documentElement.removeAttribute('data-theme');
                    try { localStorage.setItem('simpelfas-theme', 'light'); } catch (e) {}
                } else {
                    document.documentElement.setAttribute('data-theme', 'dark');
                    try { localStorage.setItem('simpelfas-theme', 'dark'); } catch (e) {}
                }
                syncLabel();
            });
        })();
    </script>
</body>
</html>
