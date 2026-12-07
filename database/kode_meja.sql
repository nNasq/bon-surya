-- =====================================================================
--  BON SURYA — Kode unik per meja (dipakai untuk QR meja & layar pelayan)
--  Untuk database yang SUDAH berjalan. Aman dijalankan berulang.
--  Kode: 8 karakter huruf besar/angka tanpa karakter membingungkan (0/O, 1/I/L),
--  dibuat otomatis oleh pbl_random_code(8). Meja baru otomatis mendapat kode.
-- =====================================================================
ALTER TABLE pbl_tables ADD COLUMN IF NOT EXISTS unique_code VARCHAR(12);

-- isi meja lama; ulangi bila kebetulan ada kode kembar (nyaris mustahil)
DO $$
DECLARE r RECORD; k TEXT;
BEGIN
    FOR r IN SELECT id FROM pbl_tables WHERE unique_code IS NULL LOOP
        LOOP
            k := pbl_random_code(8);
            EXIT WHEN NOT EXISTS (SELECT 1 FROM pbl_tables WHERE unique_code = k);
        END LOOP;
        UPDATE pbl_tables SET unique_code = k WHERE id = r.id;
    END LOOP;
END $$;

ALTER TABLE pbl_tables ALTER COLUMN unique_code SET DEFAULT pbl_random_code(8);
ALTER TABLE pbl_tables ALTER COLUMN unique_code SET NOT NULL;

DO $$ BEGIN
    IF NOT EXISTS (SELECT 1 FROM pg_constraint WHERE conname = 'pbl_tables_unique_code_key') THEN
        ALTER TABLE pbl_tables ADD CONSTRAINT pbl_tables_unique_code_key UNIQUE (unique_code);
    END IF;
END $$;

-- Cek: SELECT table_number, unique_code, qr_token FROM pbl_tables ORDER BY table_number;
