<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/ticket_repository.php';

$allowedPrioritas = ['Rendah', 'Sedang', 'Tinggi'];
$kategoriList     = ['AC', 'Proyektor', 'Toilet', 'Listrik', 'Meja/Kursi', 'Jaringan/WiFi', 'Lainnya'];

$errors = [];
$old = [
    'judul'     => '',
    'lokasi'    => '',
    'kategori'  => '',
    'prioritas' => 'Sedang',
    'deskripsi' => '',
];

function e(?string $val): string
{
    return htmlspecialchars((string) $val, ENT_QUOTES, 'UTF-8');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $old['judul']     = trim((string) ($_POST['judul'] ?? ''));
    $old['lokasi']    = trim((string) ($_POST['lokasi'] ?? ''));
    $old['kategori']  = trim((string) ($_POST['kategori'] ?? ''));
    $old['prioritas'] = trim((string) ($_POST['prioritas'] ?? 'Sedang'));
    $old['deskripsi'] = trim((string) ($_POST['deskripsi'] ?? ''));

    // Validasi input teks
    if ($old['judul'] === '') {
        $errors[] = 'Judul keluhan wajib diisi.';
    } elseif (mb_strlen($old['judul']) > 150) {
        $errors[] = 'Judul maksimal 150 karakter.';
    }

    if ($old['lokasi'] === '') {
        $errors[] = 'Lokasi fasilitas wajib diisi.';
    } elseif (mb_strlen($old['lokasi']) > 100) {
        $errors[] = 'Lokasi maksimal 100 karakter.';
    }

    if ($old['kategori'] === '') {
        $errors[] = 'Kategori wajib dipilih atau diisi.';
    } elseif (mb_strlen($old['kategori']) > 50) {
        $errors[] = 'Kategori maksimal 50 karakter.';
    }

    if (!in_array($old['prioritas'], $allowedPrioritas, true)) {
        $errors[] = 'Prioritas tidak valid.';
    }

    if ($old['deskripsi'] === '') {
        $errors[] = 'Deskripsi keluhan wajib diisi.';
    }

    // Validasi & proses upload lampiran (opsional)
    $lampiranPath = null;
    if (isset($_FILES['lampiran']) && $_FILES['lampiran']['error'] !== UPLOAD_ERR_NO_FILE) {
        $file = $_FILES['lampiran'];

        if ($file['error'] !== UPLOAD_ERR_OK) {
            $errors[] = 'Gagal mengunggah file lampiran (kode error: ' . (int) $file['error'] . ').';
        } else {
            $maxBytes = 2 * 1024 * 1024; // 2 MB
            if ($file['size'] > $maxBytes) {
                $errors[] = 'Ukuran file lampiran maksimal 2 MB.';
            } else {
                $allowedMimeToExt = [
                    'image/jpeg'      => 'jpg',
                    'image/png'       => 'png',
                    'image/webp'      => 'webp',
                    'application/pdf' => 'pdf',
                ];

                $finfo = new finfo(FILEINFO_MIME_TYPE);
                $mime  = $finfo->file($file['tmp_name']);

                if (!isset($allowedMimeToExt[$mime])) {
                    $errors[] = 'Format lampiran hanya boleh JPG, PNG, WEBP, atau PDF.';
                } else {
                    $uploadDir = __DIR__ . '/uploads';
                    if (!is_dir($uploadDir) && !mkdir($uploadDir, 0775, true)) {
                        $errors[] = 'Folder upload tidak dapat dibuat.';
                    } else {
                        $ext      = $allowedMimeToExt[$mime];
                        $fileName = time() . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
                        $destPath = $uploadDir . '/' . $fileName;

                        if (move_uploaded_file($file['tmp_name'], $destPath)) {
                            $lampiranPath = 'uploads/' . $fileName;
                        } else {
                            $errors[] = 'Gagal menyimpan file lampiran ke server.';
                        }
                    }
                }
            }
        }
    }

    // Simpan ke database jika tidak ada error
    if (empty($errors)) {
        try {
            createTicket([
                'judul'     => $old['judul'],
                'lokasi'    => $old['lokasi'],
                'kategori'  => $old['kategori'],
                'prioritas' => $old['prioritas'],
                'deskripsi' => $old['deskripsi'],
                'lampiran'  => $lampiranPath,
            ]);

            header('Location: index.php');
            exit;
        } catch (Throwable $e) {
            $errors[] = 'Terjadi kesalahan saat menyimpan tiket ke database.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>SIMPELFAS — Buat Tiket Keluhan</title>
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
        .form-card { padding: var(--space-6); max-width: 720px; margin: 0 auto; }
        .form-grid { display: grid; gap: var(--space-4); }
        .form-row-2 { display: grid; grid-template-columns: 1fr 1fr; gap: var(--space-4); }
        .form-group { display: flex; flex-direction: column; gap: 6px; }
        .form-label { font-size: 0.875rem; font-weight: 600; color: var(--text-primary); }
        .form-label .req { color: #DC2626; }
        .form-hint { font-size: 0.8rem; color: var(--text-muted); }
        .form-card .input-control,
        .form-card .select-control,
        .form-card textarea {
            width: 100%;
            box-sizing: border-box;
        }
        .form-card textarea {
            min-height: 120px;
            padding: 10px 12px;
            border: 1px solid var(--border-color);
            border-radius: var(--radius-sm);
            background: var(--bg-surface);
            color: var(--text-primary);
            font: inherit;
            resize: vertical;
        }
        .alert-error {
            background: #FEE2E2;
            color: #991B1B;
            border: 1px solid #FCA5A5;
            border-radius: var(--radius-sm);
            padding: 12px 16px;
            margin-bottom: var(--space-4);
            font-size: 0.9rem;
        }
        .alert-error ul { margin: 6px 0 0 18px; padding: 0; }
        .form-footer { display: flex; gap: var(--space-3); justify-content: flex-end; margin-top: var(--space-2); }
        @media (max-width: 640px) {
            .form-row-2 { grid-template-columns: 1fr; }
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
        <section class="surface form-card">
            <div class="section-header" style="padding: 0 0 var(--space-4) 0;">
                <h2 class="section-title">Buat Tiket Keluhan Baru</h2>
            </div>

            <?php if (!empty($errors)): ?>
                <div class="alert-error" role="alert">
                    <strong>Periksa kembali input berikut:</strong>
                    <ul>
                        <?php foreach ($errors as $err): ?>
                            <li><?= e($err) ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>

            <form method="POST" action="create.php" enctype="multipart/form-data" class="form-grid">
                <div class="form-group">
                    <label for="judul" class="form-label">Judul Keluhan <span class="req">*</span></label>
                    <input type="text" id="judul" name="judul" class="input-control" maxlength="150"
                           value="<?= e($old['judul']) ?>" placeholder="Contoh: AC tidak dingin" required>
                </div>

                <div class="form-row-2">
                    <div class="form-group">
                        <label for="lokasi" class="form-label">Lokasi <span class="req">*</span></label>
                        <input type="text" id="lokasi" name="lokasi" class="input-control" maxlength="100"
                               value="<?= e($old['lokasi']) ?>" placeholder="Contoh: Lab Komputer 1" required>
                    </div>

                    <div class="form-group">
                        <label for="kategori" class="form-label">Kategori <span class="req">*</span></label>
                        <select id="kategori" name="kategori" class="select-control" required>
                            <option value="">-- Pilih Kategori --</option>
                            <?php foreach ($kategoriList as $kat): ?>
                                <option value="<?= e($kat) ?>" <?= $old['kategori'] === $kat ? 'selected' : '' ?>>
                                    <?= e($kat) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <div class="form-row-2">
                    <div class="form-group">
                        <label for="prioritas" class="form-label">Prioritas <span class="req">*</span></label>
                        <select id="prioritas" name="prioritas" class="select-control" required>
                            <?php foreach ($allowedPrioritas as $prio): ?>
                                <option value="<?= e($prio) ?>" <?= $old['prioritas'] === $prio ? 'selected' : '' ?>>
                                    <?= e($prio) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group">
                        <label for="lampiran" class="form-label">Lampiran (Opsional)</label>
                        <input type="file" id="lampiran" name="lampiran" class="input-control"
                               accept=".jpg,.jpeg,.png,.webp,.pdf">
                        <span class="form-hint">Format: JPG, PNG, WEBP, atau PDF (maks. 2 MB).</span>
                    </div>
                </div>

                <div class="form-group">
                    <label for="deskripsi" class="form-label">Deskripsi Masalah <span class="req">*</span></label>
                    <textarea id="deskripsi" name="deskripsi" placeholder="Jelaskan kondisi kerusakan secara singkat dan jelas..." required><?= e($old['deskripsi']) ?></textarea>
                </div>

                <div class="form-footer">
                    <a href="index.php" class="btn btn-ghost">Batal</a>
                    <button type="submit" class="btn btn-primary">Kirim Tiket</button>
                </div>
            </form>
        </section>
    </main>
</body>
</html>