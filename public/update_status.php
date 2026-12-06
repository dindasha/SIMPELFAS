<?php

declare(strict_types=1);

session_start();

require_once __DIR__ . '/../src/ticket_repository.php';

function e(?string $val): string
{
    return htmlspecialchars((string) $val, ENT_QUOTES, 'UTF-8');
}

function renderStatusErrorPage(int $httpCode, string $title, string $message, ?int $ticketId = null): never
{
    http_response_code($httpCode);
    $backUrl   = $ticketId !== null && $ticketId > 0 ? 'detail.php?id=' . $ticketId : 'index.php';
    $backLabel = $ticketId !== null && $ticketId > 0 ? 'Kembali ke Detail Tiket' : 'Kembali ke Daftar Tiket';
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
            <section class="surface empty-state">
                <p class="empty-title"><?= e($title) ?></p>
                <p class="empty-desc"><?= e($message) ?></p>
                <a href="<?= e($backUrl) ?>" class="btn btn-primary"><?= e($backLabel) ?></a>
            </section>
        </main>
    </body>
    </html>
    <?php
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    renderStatusErrorPage(405, 'Metode Tidak Diizinkan', 'Perubahan status tiket hanya dapat dilakukan melalui permintaan POST.');
}

$sessionToken = (string) ($_SESSION['csrf_token'] ?? '');
$postToken    = (string) ($_POST['csrf_token'] ?? '');
if ($sessionToken === '' || !hash_equals($sessionToken, $postToken)) {
    renderStatusErrorPage(403, 'Akses Ditolak', 'Token keamanan tidak valid atau sesi telah kedaluwarsa. Muat ulang halaman detail tiket lalu coba lagi.');
}

$ticketId = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT);
if ($ticketId === false || $ticketId === null || $ticketId <= 0) {
    renderStatusErrorPage(400, 'ID Tiket Tidak Valid', 'ID tiket yang dikirim tidak valid.');
}

$allowedStatuses = ['Open', 'Diproses', 'Selesai'];
$newStatus       = trim((string) ($_POST['status'] ?? ''));

if (!in_array($newStatus, $allowedStatuses, true)) {
    $_SESSION['flash'] = [
        'type'    => 'error',
        'message' => 'Status tujuan tidak valid. Pilih Open, Diproses, atau Selesai.',
    ];
    header('Location: detail.php?id=' . $ticketId);
    exit;
}

try {
    $ticket = getTicketById($ticketId);
} catch (Throwable $e) {
    $_SESSION['flash'] = [
        'type'    => 'error',
        'message' => 'Terjadi kesalahan saat memeriksa data tiket di database.',
    ];
    header('Location: detail.php?id=' . $ticketId);
    exit;
}

if ($ticket === null) {
    renderStatusErrorPage(404, 'Tiket Tidak Ditemukan', 'Tiket dengan ID #' . $ticketId . ' tidak ditemukan.');
}

$oldStatus = (string) ($ticket['status'] ?? '');
if ($oldStatus === $newStatus) {
    $_SESSION['flash'] = [
        'type'    => 'info',
        'message' => 'Status tiket #' . $ticketId . ' sudah berada pada status ' . $newStatus . '.',
    ];
    header('Location: detail.php?id=' . $ticketId);
    exit;
}

try {
    $updated = updateTicketStatus($ticketId, $newStatus);
    if ($updated) {
        $_SESSION['flash'] = [
            'type'    => 'success',
            'message' => 'Status tiket #' . $ticketId . ' berhasil diubah dari ' . $oldStatus . ' menjadi ' . $newStatus . '.',
        ];
    } else {
        $_SESSION['flash'] = [
            'type'    => 'error',
            'message' => 'Gagal memperbarui status tiket.',
        ];
    }
} catch (Throwable $e) {
    $_SESSION['flash'] = [
        'type'    => 'error',
        'message' => 'Terjadi kesalahan saat menyimpan perubahan status ke database.',
    ];
}

header('Location: detail.php?id=' . $ticketId);
exit;
