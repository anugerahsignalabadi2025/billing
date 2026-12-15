# Pilih database billing_asa di phpMyAdmin, lalu jalankan skrip ini satu kali.
# Menambahkan warna penanda yang disimpan untuk setiap ODP.

ALTER TABLE odp
    ADD COLUMN marker_color CHAR(7) NOT NULL DEFAULT '#e74a3b' AFTER longitude;
