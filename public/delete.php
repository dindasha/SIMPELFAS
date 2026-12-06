<?php

declare(strict_types=1);

session_start();

require_once __DIR__ . '/../src/ticket_repository.php';

function e(?string $val): string
{
    return htmlspecialchars((string) $val, ENT_QUOTES, 'UTF-8');
}

function renderDeletePage(int $httpCode, string $title, string $message, ?string $detail = null, ?array $confirmForm = null): never
{
    http_response_code($httpCode);
    ?>
    <!DOCTYPE html>
    <html lang="id">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>SIMPELFAS — <?= e($title) ?></title>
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
            .result-card {
                max-width: 600px;
                margin: 0 auto;
                padding: var(--space-6);
                text-align: center;
            }
            .result-title {
                margin: 0 0 var(--space-2);
                font-size: 18px;
                font-weight: 700;
                color: var(--text-primary);
            }
            .result-desc {
                margin: 0 0 var(--space-3);
                font-size: 14px;
                color: var(--text-secondary);
                line-height: 1.6;
            }
            .result-detail {
                margin: 0 0 var(--space-4);
                font-size: 13px;
                color: var(--text-muted);
            }
            .result-actions {
                display: flex;
                justify-content: center;
                gap: var(--space-3);
                flex-wrap: wrap;
                margin-top: var(--space-4);
            }
            .btn-danger {
                background-color: #DC2626;
                color: #FFFFFF;
            }
            .btn-danger:hover {
                background-color: #B91C1C;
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
                    <a href="index.php" class="btn btn-secondary">Kembali ke Daftar</a>
                </div>
            </div>
        </header>

        <main class="container main-content">
            <section class="surface result-card">
                <h2 class="result-title"><?= e($title) ?></h2>
                <p class="result-desc"><?= e($message) ?></p>
                <?php if ($detail !== null && $detail !== ''): ?>
                    <p class="result-detail"><?= e($detail) ?></p>
                <?php endif; ?>

                <?php if ($confirmForm !== null): ?>
                    <form method="POST" action="delete.php" class="result-actions">
                        <input type="hidden" name="csrf_token" value="<?= e($confirmForm['csrf_token']) ?>">
                        <input type="hidden" name="id" value="<?= (int) $confirmForm['id'] ?>">
                        <input type="hidden" name="confirmed" value="1">
                        <?php if (!empty($confirmForm['tidak_valid'])): ?>
                            <input type="hidden" name="tidak_valid" value="1">
                        <?php endif; ?>
                        <a href="detail.php?id=<?= (int) $confirmForm['id'] ?>" class="btn btn-ghost">Batal</a>
                        <button type="submit" class="btn btn-danger">Ya, Hapus Tiket</button>
                    </form>
                <?php else: ?>
                    <div class="result-actions">
                        <a href="index.php" class="btn btn-primary">Kembali ke Daftar Tiket</a>
                    </div>
                <?php endif; ?>
            </section>
        </main>
    </body>
    </html>
    <?php
    exit;
}

function deleteSafeAttachment(?string $lampiran): string
{
    if ($lampiran === null || trim($lampiran) === '') {
        return 'none';
    }

    $normalized = ltrim(str_replace('\\', '/', trim($lampiran)), '/');
    $uploadsDir = realpath(__DIR__ . '/uploads');
    $targetPath = realpath(__DIR__ . '/' . $normalized);

    if ($uploadsDir === false || $targetPath === false) {
        return 'missing';
    }

    $uploadsPrefix = rtrim($uploadsDir, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
    if (!str_starts_with($targetPath, $uploadsPrefix) || !is_file($targetPath) || basename($targetPath) === '.gitkeep') {
        return 'missing';
    }

    return @unlink($targetPath) ? 'deleted' : 'failed';
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    renderDeletePage(405, 'Metode Tidak Diizinkan', 'Penghapusan tiket hanya dapat dilakukan melalui permintaan POST.');
}

$sessionToken = (string) ($_SESSION['csrf_token'] ?? '');
$postToken    = (string) ($_POST['csrf_token'] ?? '');
if ($sessionToken === '' || !hash_equals($sessionToken, $postToken)) {
    renderDeletePage(403, 'Akses Ditolak', 'Token keamanan tidak valid atau sesi telah kedaluwarsa. Muat ulang halaman detail tiket lalu coba lagi.');
}

$ticketId = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT);
if ($ticketId === false || $ticketId === null || $ticketId <= 0) {
    renderDeletePage(400, 'ID Tiket Tidak Valid', 'ID tiket yang dikirim tidak valid.');
}

try {
    $ticket = getTicketById($ticketId);
} catch (Throwable $e) {
    renderDeletePage(500, 'Kesalahan Database', 'Gagal memeriksa data tiket dari database.');
}

if ($ticket === null) {
    renderDeletePage(404, 'Tiket Tidak Ditemukan', 'Tiket dengan ID #' . $ticketId . ' tidak ditemukan atau sudah dihapus.');
}

$status       = (string) ($ticket['status'] ?? '');
$isSelesai    = $status === 'Selesai';
$isTidakValid = isset($_POST['tidak_valid']) && $_POST['tidak_valid'] === '1';

if (!$isSelesai && !$isTidakValid) {
    $_SESSION['flash'] = [
        'type'    => 'error',
        'message' => 'Tiket berstatus ' . $status . ' hanya dapat dihapus jika ditandai sebagai tidak valid.',
    ];
    header('Location: detail.php?id=' . $ticketId);
    exit;
}

if (($_POST['confirmed'] ?? '') !== '1') {
    renderDeletePage(
        200,
        'Konfirmasi Penghapusan Tiket',
        'Apakah Anda yakin ingin menghapus tiket #' . $ticketId . ' ("' . ($ticket['judul'] ?? '') . '")?',
        !empty($ticket['lampiran']) ? 'Lampiran terkait juga akan dihapus secara permanen.' : 'Tindakan ini tidak dapat dibatalkan.',
        [
            'csrf_token'  => $sessionToken,
            'id'          => $ticketId,
            'tidak_valid' => $isTidakValid,
        ]
    );
}

try {
    $deleted = deleteTicket($ticketId);
} catch (Throwable $e) {
    renderDeletePage(500, 'Gagal Menghapus Tiket', 'Terjadi kesalahan saat menghapus tiket dari database.');
}

if (!$deleted) {
    renderDeletePage(500, 'Gagal Menghapus Tiket', 'Tiket #' . $ticketId . ' gagal dihapus dari database.');
}

$attachmentResult = deleteSafeAttachment($ticket['lampiran'] ?? null);
$attachmentNote = match ($attachmentResult) {
    'deleted' => 'File lampiran terkait juga telah dihapus.',
    'missing' => 'Tiket memiliki catatan lampiran, namun file tidak ditemukan di server.',
    'failed'  => 'Tiket dihapus, namun file lampiran gagal dihapus dari server.',
    default   => null,
};

$reasonLabel = $isSelesai ? 'tiket selesai' : 'tiket tidak valid';
renderDeletePage(
    200,
    'Tiket Berhasil Dihapus',
    'Tiket #' . $ticketId . ' ("' . ($ticket['judul'] ?? '') . '") berhasil dihapus sebagai ' . $reasonLabel . '.',
    $attachmentNote
);
