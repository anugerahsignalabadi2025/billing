# Pilih database billing_asa di phpMyAdmin, lalu jalankan skrip ini satu kali.
# Membuat tabel ODP, menambah kolom relasi pelanggan, dan mengisi titik ODP awal.

CREATE TABLE IF NOT EXISTS odp (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    nama VARCHAR(150) NOT NULL,
    latitude DECIMAL(10,7) NOT NULL,
    longitude DECIMAL(10,7) NOT NULL,
    keterangan TEXT NULL,
    source_key VARCHAR(100) NULL,
    owner_admin_id INT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_odp_source_key (source_key),
    KEY idx_odp_owner_name (owner_admin_id, nama)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE datapelangganasa
    ADD COLUMN odp_id INT UNSIGNED NULL AFTER tanggal_pemasangan,
    ADD KEY idx_datapelangganasa_odp_id (odp_id);

INSERT INTO odp (nama, latitude, longitude, source_key, owner_admin_id) VALUES
    ('ODP Gangsalak 1', 3.6143266, 98.6644270, 'ASA:gangsalak-1', NULL),
    ('ODP Gangsalak 2', 3.6117071, 98.6641266, 'ASA:gangsalak-2', NULL),
    ('ODP Gangsalak 3', 3.6095598, 98.6639734, 'ASA:gangsalak-3', NULL),
    ('ODP Swadaya', 3.6189793, 98.6634133, 'ASA:swadaya', NULL),
    ('ODP Maruto', 3.6200785, 98.6650602, 'ASA:maruto', NULL),
    ('ODP SOSRO', 3.6212605, 98.6622673, 'ASA:sosro', NULL),
    ('ODP KARANGSARI', 3.6222340, 98.6630608, 'ASA:karangsari', NULL),
    ('ODP SPBU', 3.6127194, 98.6679329, 'ASA:spbu', NULL),
    ('ODP MASJID GANG KARTINI', 3.6214510, 98.6678765, 'ASA:masjid-gang-kartini', NULL),
    ('ODP BIDAN', 3.6203044, 98.6666771, 'ASA:bidan', NULL),
    ('OLT+ODP KARYA SETUJU', 3.6117996, 98.6685011, 'ASA:karya-setuju', NULL),
    ('ODP GANG LANGGAR', 3.6218044, 98.6682905, 'ASA:gang-langgar', NULL),
    ('ODP JEMBATAN SUFINAZIS', 3.6169159, 98.6639130, 'ASA:jembatan-sufinazis', NULL),
    ('ODP SALES 1', 3.5953229, 98.6409840, 'SALES:odp-1', NULL),
    ('ODP SALES 2', 3.5956206, 98.6393357, 'SALES:odp-2', NULL)
ON DUPLICATE KEY UPDATE
    nama = VALUES(nama),
    latitude = VALUES(latitude),
    longitude = VALUES(longitude);
