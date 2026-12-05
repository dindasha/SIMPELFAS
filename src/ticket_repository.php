<?php

require_once __DIR__ . '/../config/db.php';

function getAllTickets(?string $status = null, ?string $prioritas = null, ?string $keyword = null): array
{
    $pdo = getDbConnection();
    $sql = 'SELECT * FROM tickets WHERE 1=1';
    $params = [];

    if ($status !== null && $status !== '' && $status !== 'Semua') {
        $sql .= ' AND status = :status';
        $params[':status'] = $status;
    }

    if ($prioritas !== null && $prioritas !== '' && $prioritas !== 'Semua') {
        $sql .= ' AND prioritas = :prioritas';
        $params[':prioritas'] = $prioritas;
    }

    if ($keyword !== null && trim($keyword) !== '') {
        $sql .= ' AND (judul ILIKE :keyword OR lokasi ILIKE :keyword OR kategori ILIKE :keyword)';
        $params[':keyword'] = '%' . trim($keyword) . '%';
    }

    $sql .= ' ORDER BY created_at DESC';

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);

    return $stmt->fetchAll();
}

function getTicketStats(): array
{
    $pdo = getDbConnection();
    $sql = "SELECT
                COUNT(*) AS total,
                COUNT(*) FILTER (WHERE status = 'Open') AS open_count,
                COUNT(*) FILTER (WHERE status = 'Diproses') AS diproses_count,
                COUNT(*) FILTER (WHERE status = 'Selesai') AS selesai_count
            FROM tickets";

    return $pdo->query($sql)->fetch();
}

function getTicketById(int $id): ?array
{
    $pdo = getDbConnection();
    $stmt = $pdo->prepare('SELECT * FROM tickets WHERE id = :id');
    $stmt->execute([':id' => $id]);

    $result = $stmt->fetch();
    return $result ?: null;
}

function createTicket(array $data): int
{
    $pdo = getDbConnection();

    $allowedPrioritas = ['Rendah', 'Sedang', 'Tinggi'];
    $prioritas = in_array($data['prioritas'] ?? '', $allowedPrioritas, true)
        ? $data['prioritas']
        : 'Sedang';

    $sql = 'INSERT INTO tickets (judul, lokasi, kategori, prioritas, deskripsi, lampiran)
            VALUES (:judul, :lokasi, :kategori, :prioritas, :deskripsi, :lampiran)
            RETURNING id';

    $stmt = $pdo->prepare($sql);
    $stmt->execute([
        ':judul'     => trim($data['judul']),
        ':lokasi'    => trim($data['lokasi']),
        ':kategori'  => trim($data['kategori']),
        ':prioritas' => $prioritas,
        ':deskripsi' => trim($data['deskripsi']),
        ':lampiran'  => $data['lampiran'] ?? null,
    ]);

    return (int) $stmt->fetchColumn();
}

function updateTicketStatus(int $id, string $status): bool
{
    $allowedStatus = ['Open', 'Diproses', 'Selesai'];
    if (!in_array($status, $allowedStatus, true)) {
        return false;
    }

    $pdo = getDbConnection();
    $stmt = $pdo->prepare(
        'UPDATE tickets SET status = :status, updated_at = NOW() WHERE id = :id'
    );

    return $stmt->execute([
        ':status' => $status,
        ':id'     => $id,
    ]);
}

function deleteTicket(int $id): bool
{
    $pdo = getDbConnection();
    $stmt = $pdo->prepare('DELETE FROM tickets WHERE id = :id');
    return $stmt->execute([':id' => $id]);
}