    # Pilih database billing_asa di phpMyAdmin, lalu jalankan skrip ini satu kali.
    # Menyimpan pilihan rasio splitter PLC tiap ODP untuk menampilkan estimasi redaman.

    ALTER TABLE odp
        ADD COLUMN splitter_ratio TINYINT UNSIGNED NULL AFTER source_key;
