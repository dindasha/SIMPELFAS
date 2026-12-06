<?php

declare(strict_types=1);

session_start();

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$csrfToken = $_SESSION['csrf_token'];

$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);

require_once __DIR__ . '/../src/ticket_repository.php';

function e(?string $val): string
{
    return htmlspecialchars((string) $val, ENT_QUOTES, 'UTF-8');
}

function formatTanggalLengkap(?string $raw): string
{
    if (!$raw) {
        return '-';
    }
    $ts = strtotime($raw);
    if ($ts === false) {
        return $raw;
    }
    $bulan = [
        1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
        5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
        9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
    ];
    $m = (int) date('n', $ts);
    return date('j', $ts) . ' ' . ($bulan[$m] ?? date('M', $ts)) . ' ' . date('Y, H:i', $ts);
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

function formatBytes(int $bytes): string
{
    if ($bytes < 1024) {
        return $bytes . ' B';
    }
    if ($bytes < 1024 * 1024) {
        return number_format($bytes / 1024, 1) . ' KB';
    }
    return number_format($bytes / (1024 * 1024), 2) . ' MB';
}

function resolveSafeAttachment(?string $lampiran): ?array
{
    if ($lampiran === null || trim($lampiran) === '') {
        return null;
    }

    $normalized = ltrim(str_replace('\\', '/', trim($lampiran)), '/');
    $uploadsDir = realpath(__DIR__ . '/uploads');
    $targetPath = realpath(__DIR__ . '/' . $normalized);

    if ($uploadsDir === false || $targetPath === false) {
        return [
            'exists'   => false,
            'filename' => basename($normalized),
        ];
    }

    $uploadsPrefix = rtrim($uploadsDir, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
    $filename      = basename($targetPath);
    if (!str_starts_with($targetPath, $uploadsPrefix) || !is_file($targetPath) || $filename === '.gitkeep') {
        return [
            'exists'   => false,
            'filename' => basename($normalized),
        ];
    }

    $ext      = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
    $size     = filesize($targetPath);

    return [
        'exists'   => true,
        'webPath'  => 'uploads/' . rawurlencode($filename),
        'filename' => $filename,
        'ext'      => $ext,
        'isImage'  => in_array($ext, ['jpg', 'jpeg', 'png', 'webp', 'gif'], true),
        'isPdf'    => $ext === 'pdf',
        'size'     => $size !== false ? $size : 0,
    ];
}

$ticketId = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT);
$ticket = null;
$notFoundMessage = null;

if ($ticketId === false || $ticketId === null || $ticketId <= 0) {
    http_response_code(400);
    $notFoundMessage = 'ID tiket tidak valid.';
} else {
    try {
        $ticket = getTicketById($ticketId);
        if ($ticket === null) {
            http_response_code(404);
            $notFoundMessage = 'Tiket dengan ID #' . $ticketId . ' tidak ditemukan.';
        }
    } catch (Throwable $e) {
        http_response_code(500);
        $notFoundMessage = 'Gagal memuat data tiket dari database.';
    }
}

$allowedStatuses = ['Open', 'Diproses', 'Selesai'];
$attachment = $ticket !== null ? resolveSafeAttachment($ticket['lampiran'] ?? null) : null;
$nextStatus = null;
if ($ticket !== null) {
    $nextStatus = match ($ticket['status'] ?? '') {
        'Open'     => 'Diproses',
        'Diproses' => 'Selesai',
        default    => null,
    };
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>SIMPELFAS — <?= $ticket !== null ? e($ticket['judul']) : 'Detail Tiket' ?></title>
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
    <style>
        .alert-banner {
            padding: 12px 16px;
            border-radius: var(--radius-sm);
            border: 1px solid var(--border-color);
            font-size: 13px;
            font-weight: 500;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: var(--space-3);
        }
        .alert-success {
            background-color: var(--status-selesai-bg);
            color: var(--status-selesai-text);
            border-color: transparent;
        }
        .alert-error {
            background-color: var(--prio-tinggi-bg);
            color: var(--prio-tinggi-text);
            border-color: transparent;
        }
        .alert-info {
            background-color: var(--status-diproses-bg);
            color: var(--status-diproses-text);
            border-color: transparent;
        }
        .detail-layout {
            display: grid;
            grid-template-columns: minmax(0, 2fr) minmax(280px, 1fr);
            gap: var(--space-4);
            align-items: start;
        }
        .detail-stack {
            display: flex;
            flex-direction: column;
            gap: var(--space-4);
        }
        .card-body {
            padding: var(--space-4);
        }
        .ticket-head {
            display: flex;
            flex-direction: column;
            gap: var(--space-3);
            padding: var(--space-4);
            border-bottom: 1px solid var(--border-color);
        }
        .ticket-badges {
            display: flex;
            align-items: center;
            gap: var(--space-2);
            flex-wrap: wrap;
        }
        .ticket-id {
            font-size: 12px;
            font-weight: 700;
            color: var(--text-muted);
            font-variant-numeric: tabular-nums;
        }
        .detail-title {
            margin: 0;
            font-size: 20px;
            font-weight: 700;
            line-height: 1.3;
            color: var(--text-primary);
        }
        .status-flow {
            display: flex;
            align-items: center;
            gap: var(--space-2);
            flex-wrap: wrap;
            padding-top: var(--space-1);
        }
        .flow-step {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 4px 10px;
            border-radius: var(--radius-sm);
            font-size: 12px;
            font-weight: 600;
            background-color: var(--bg-subtle);
            color: var(--text-muted);
            border: 1px solid var(--border-color);
        }
        .flow-step.is-done {
            background-color: var(--status-selesai-bg);
            color: var(--status-selesai-text);
            border-color: transparent;
        }
        .flow-step.is-current {
            background-color: var(--accent);
            color: var(--accent-text);
            border-color: transparent;
        }
        .flow-arrow {
            color: var(--text-muted);
            font-size: 12px;
        }
        .meta-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: var(--space-3);
            padding-bottom: var(--space-4);
            border-bottom: 1px solid var(--border-color);
        }
        .meta-item {
            display: flex;
            flex-direction: column;
            gap: 2px;
        }
        .meta-label {
            font-size: 12px;
            font-weight: 600;
            color: var(--text-muted);
        }
        .meta-value {
            font-size: 14px;
            color: var(--text-primary);
            font-weight: 500;
        }
        .desc-block {
            padding-top: var(--space-4);
        }
        .desc-heading {
            margin: 0 0 var(--space-2);
            font-size: 13px;
            font-weight: 600;
            color: var(--text-muted);
        }
        .desc-text {
            margin: 0;
            color: var(--text-secondary);
            white-space: pre-line;
            line-height: 1.6;
        }
        .attachment-preview-wrap {
            background-color: var(--bg-subtle);
            border: 1px solid var(--border-color);
            border-radius: var(--radius-sm);
            padding: var(--space-3);
            display: flex;
            justify-content: center;
            align-items: center;
            margin-bottom: var(--space-3);
        }
        .attachment-img {
            max-width: 100%;
            max-height: 420px;
            object-fit: contain;
            border-radius: var(--radius-sm);
        }
        .attachment-pdf {
            width: 100%;
            height: 440px;
            border: 0;
            border-radius: var(--radius-sm);
            background-color: #FFFFFF;
        }
        .attachment-bar {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: var(--space-3);
            flex-wrap: wrap;
        }
        .attachment-meta {
            display: flex;
            flex-direction: column;
            gap: 2px;
        }
        .attachment-name {
            font-weight: 600;
            font-size: 13px;
            word-break: break-all;
        }
        .attachment-size {
            font-size: 12px;
            color: var(--text-muted);
        }
        .action-form {
            display: flex;
            flex-direction: column;
            gap: var(--space-3);
        }
        .action-form .select-control {
            width: 100%;
        }
        .action-note {
            margin: 0;
            font-size: 12px;
            color: var(--text-muted);
            line-height: 1.5;
        }
        .check-row {
            display: flex;
            align-items: flex-start;
            gap: var(--space-2);
            font-size: 13px;
            color: var(--text-secondary);
            cursor: pointer;
        }
        .check-row input {
            margin-top: 2px;
        }
        .btn-danger {
            background-color: #DC2626;
            color: #FFFFFF;
        }
        .btn-danger:hover {
            background-color: #B91C1C;
        }
        .btn-full {
            width: 100%;
        }
        @media (max-width: 860px) {
            .detail-layout {
                grid-template-columns: 1fr;
            }
        }
        @media (max-width: 540px) {
            .meta-grid {
                grid-template-columns: 1fr;
            }
        }
    </style>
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
                <a href="index.php" class="btn btn-secondary">Kembali ke Daftar</a>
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

        <?php if ($ticket === null): ?>
            <section class="surface empty-state">
                <p class="empty-title"><?= e($notFoundMessage ?? 'Tiket tidak ditemukan.') ?></p>
                <p class="empty-desc">Periksa kembali tautan atau kembali ke daftar tiket.</p>
                <a href="index.php" class="btn btn-primary">Kembali ke Daftar Tiket</a>
            </section>
        <?php else: ?>
            <?php
                $currentStatus = (string) ($ticket['status'] ?? 'Open');
                $currentIndex  = array_search($currentStatus, $allowedStatuses, true);
            ?>
            <div class="detail-layout">
                <div class="detail-stack">
                    <section class="surface" aria-label="Informasi tiket">
                        <div class="ticket-head">
                            <div class="ticket-badges">
                                <span class="ticket-id">Tiket #<?= (int) $ticket['id'] ?></span>
                                <span class="badge <?= badgeStatusClass($currentStatus) ?>"><?= e($currentStatus) ?></span>
                                <span class="badge <?= badgePrioritasClass((string) ($ticket['prioritas'] ?? '')) ?>">
                                    Prioritas <?= e($ticket['prioritas'] ?? '-') ?>
                                </span>
                            </div>

                            <h2 class="detail-title"><?= e($ticket['judul'] ?? '') ?></h2>

                            <div class="status-flow" aria-label="Alur status tiket">
                                <?php foreach ($allowedStatuses as $idx => $step): ?>
                                    <?php
                                        $stepClass = '';
                                        if ($currentIndex !== false) {
                                            if ($idx < $currentIndex) {
                                                $stepClass = ' is-done';
                                            } elseif ($idx === $currentIndex) {
                                                $stepClass = ' is-current';
                                            }
                                        }
                                    ?>
                                    <span class="flow-step<?= $stepClass ?>"><?= e($step) ?></span>
                                    <?php if ($idx < count($allowedStatuses) - 1): ?>
                                        <span class="flow-arrow" aria-hidden="true">&rarr;</span>
                                    <?php endif; ?>
                                <?php endforeach; ?>
                            </div>
                        </div>

                        <div class="card-body">
                            <div class="meta-grid">
                                <div class="meta-item">
                                    <span class="meta-label">Lokasi</span>
                                    <span class="meta-value"><?= e($ticket['lokasi'] ?? '-') ?></span>
                                </div>
                                <div class="meta-item">
                                    <span class="meta-label">Kategori</span>
                                    <span class="meta-value"><?= e($ticket['kategori'] ?? '-') ?></span>
                                </div>
                                <div class="meta-item">
                                    <span class="meta-label">Tanggal Dilaporkan</span>
                                    <span class="meta-value"><?= e(formatTanggalLengkap($ticket['created_at'] ?? null)) ?></span>
                                </div>
                                <div class="meta-item">
                                    <span class="meta-label">Terakhir Diperbarui</span>
                                    <span class="meta-value"><?= e(formatTanggalLengkap($ticket['updated_at'] ?? null)) ?></span>
                                </div>
                            </div>

                            <div class="desc-block">
                                <h3 class="desc-heading">Deskripsi Masalah</h3>
                                <p class="desc-text"><?= e($ticket['deskripsi'] ?? '-') ?></p>
                            </div>
                        </div>
                    </section>

                    <section class="surface" aria-label="Lampiran tiket">
                        <div class="section-header">
                            <h3 class="section-title">Lampiran</h3>
                        </div>
                        <div class="card-body">
                            <?php if ($attachment === null): ?>
                                <p class="action-note">Tidak ada lampiran pada tiket ini.</p>
                            <?php elseif (empty($attachment['exists'])): ?>
                                <p class="action-note">
                                    File lampiran (<strong><?= e($attachment['filename']) ?></strong>) tidak ditemukan di server.
                                </p>
                            <?php else: ?>
                                <?php if ($attachment['isImage']): ?>
                                    <div class="attachment-preview-wrap">
                                        <img
                                            src="<?= e($attachment['webPath']) ?>"
                                            alt="Preview lampiran <?= e($attachment['filename']) ?>"
                                            class="attachment-img"
                                        >
                                    </div>
                                <?php elseif ($attachment['isPdf']): ?>
                                    <div class="attachment-preview-wrap">
                                        <iframe
                                            src="<?= e($attachment['webPath']) ?>"
                                            title="Preview PDF <?= e($attachment['filename']) ?>"
                                            class="attachment-pdf"
                                        ></iframe>
                                    </div>
                                <?php endif; ?>

                                <div class="attachment-bar">
                                    <div class="attachment-meta">
                                        <span class="attachment-name"><?= e($attachment['filename']) ?></span>
                                        <span class="attachment-size">
                                            <?= e(strtoupper($attachment['ext'])) ?> &middot; <?= e(formatBytes((int) $attachment['size'])) ?>
                                        </span>
                                    </div>
                                    <div class="form-actions">
                                        <a href="<?= e($attachment['webPath']) ?>" target="_blank" rel="noopener noreferrer" class="btn btn-secondary">
                                            Buka Lampiran
                                        </a>
                                        <a href="<?= e($attachment['webPath']) ?>" download="<?= e($attachment['filename']) ?>" class="btn btn-primary">
                                            Unduh
                                        </a>
                                    </div>
                                </div>
                            <?php endif; ?>
                        </div>
                    </section>
                </div>

                <aside class="detail-stack" aria-label="Aksi tiket">
                    <section class="surface">
                        <div class="section-header">
                            <h3 class="section-title">Ubah Status</h3>
                        </div>
                        <div class="card-body">
                            <div class="action-form">
                                <?php if ($nextStatus !== null): ?>
                                    <form method="POST" action="update_status.php">
                                        <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                                        <input type="hidden" name="id" value="<?= (int) $ticket['id'] ?>">
                                        <input type="hidden" name="status" value="<?= e($nextStatus) ?>">
                                        <button type="submit" class="btn btn-primary btn-full">
                                            <?= $nextStatus === 'Diproses' ? 'Proses Tiket (Diproses)' : 'Tandai Selesai (Selesai)' ?>
                                        </button>
                                    </form>
                                <?php else: ?>
                                    <p class="action-note">Tiket sudah berstatus <strong>Selesai</strong>.</p>
                                <?php endif; ?>

                                <form method="POST" action="update_status.php" class="action-form">
                                    <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                                    <input type="hidden" name="id" value="<?= (int) $ticket['id'] ?>">

                                    <div>
                                        <label for="status" class="meta-label">Pilih Status Manual</label>
                                        <select id="status" name="status" class="select-control" style="margin-top: 6px;">
                                            <?php foreach ($allowedStatuses as $st): ?>
                                                <option value="<?= e($st) ?>" <?= $currentStatus === $st ? 'selected' : '' ?>>
                                                    <?= e($st) ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>

                                    <button type="submit" class="btn btn-secondary btn-full">Simpan Status</button>
                                </form>
                            </div>
                        </div>
                    </section>

                    <section class="surface">
                        <div class="section-header">
                            <h3 class="section-title">Hapus Tiket</h3>
                        </div>
                        <div class="card-body">
                            <form
                                method="POST"
                                action="delete.php"
                                class="action-form"
                                onsubmit="return confirm('Yakin ingin menghapus tiket ini beserta lampirannya (jika ada)? Tindakan ini tidak dapat dibatalkan.');"
                            >
                                <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                                <input type="hidden" name="id" value="<?= (int) $ticket['id'] ?>">
                                <input type="hidden" name="confirmed" value="1">

                                <?php if ($currentStatus === 'Selesai'): ?>
                                    <p class="action-note">
                                        Tiket sudah selesai ditangani dan dapat dihapus dari daftar.
                                    </p>
                                <?php else: ?>
                                    <p class="action-note">
                                        Tiket berstatus <strong><?= e($currentStatus) ?></strong> hanya boleh dihapus jika laporan tidak valid atau duplikat.
                                    </p>
                                    <label class="check-row">
                                        <input type="checkbox" name="tidak_valid" value="1" required>
                                        <span>Saya konfirmasi tiket ini tidak valid / duplikat.</span>
                                    </label>
                                <?php endif; ?>

                                <button type="submit" class="btn btn-danger btn-full">Hapus Tiket</button>
                            </form>
                        </div>
                    </section>
                </aside>
            </div>
        <?php endif; ?>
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
