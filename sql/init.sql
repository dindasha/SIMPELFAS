CREATE TABLE IF NOT EXISTS tickets (
    id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    judul VARCHAR(150) NOT NULL,
    lokasi VARCHAR(100) NOT NULL,
    kategori VARCHAR(50) NOT NULL,
    prioritas VARCHAR(20) NOT NULL DEFAULT 'Sedang' CHECK (prioritas IN ('Rendah', 'Sedang', 'Tinggi')),
    deskripsi TEXT NOT NULL,
    lampiran TEXT DEFAULT NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'Open' CHECK (status IN ('Open', 'Diproses', 'Selesai')),
    created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    updated_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

INSERT INTO tickets (judul, lokasi, kategori, prioritas, deskripsi, lampiran, status)
SELECT seed.judul, seed.lokasi, seed.kategori, seed.prioritas, seed.deskripsi, seed.lampiran, seed.status
FROM (
    VALUES
        ('AC tidak dingin', 'Lab Komputer 1', 'AC', 'Tinggi', 'AC bagian belakang hanya keluar angin dan mulai meneteskan air.', NULL::TEXT, 'Open'),
        ('Proyektor buram', 'Ruang Kelas 204', 'Proyektor', 'Sedang', 'Tampilan layar redup dan kabel HDMI sering lepas sendiri.', NULL::TEXT, 'Diproses'),
        ('Kran wastafel bocor', 'Toilet Lantai 1', 'Toilet', 'Rendah', 'Kran sisi kanan tidak bisa tertutup rapat.', NULL::TEXT, 'Selesai')
) AS seed(judul, lokasi, kategori, prioritas, deskripsi, lampiran, status)
WHERE NOT EXISTS (SELECT 1 FROM tickets);
