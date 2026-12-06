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
        $escapedKeyword = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], trim($keyword));
        $sql .= " AND (judul ILIKE :keyword ESCAPE '\\' OR lokasi ILIKE :keyword ESCAPE '\\' OR kategori ILIKE :keyword ESCAPE '\\')";
        $params[':keyword'] = '%' . $escapedKeyword . '%';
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

    $row = $pdo->query($sql)->fetch() ?: [];
    return [
        'total'          => (int) ($row['total'] ?? 0),
        'open_count'     => (int) ($row['open_count'] ?? 0),
        'diproses_count' => (int) ($row['diproses_count'] ?? 0),
        'selesai_count'  => (int) ($row['selesai_count'] ?? 0),
    ];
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

    $executed = $stmt->execute([
        ':status' => $status,
        ':id'     => $id,
    ]);

    return $executed && $stmt->rowCount() > 0;
}

function deleteTicket(int $id): bool
{
    $pdo = getDbConnection();
    $stmt = $pdo->prepare('DELETE FROM tickets WHERE id = :id');
    $executed = $stmt->execute([':id' => $id]);
    return $executed && $stmt->rowCount() > 0;
}