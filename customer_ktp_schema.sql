# Pilih database billing_asa di phpMyAdmin, lalu jalankan skrip ini satu kali.
# Menambah kolom nama berkas dan kunci penyimpanan privat KTP pada pelanggan.

ALTER TABLE datapelangganasa
    ADD COLUMN ktp_storage_key VARCHAR(64) NULL AFTER odp_id,
    ADD COLUMN ktp_original_name VARCHAR(255) NULL AFTER ktp_storage_key;
