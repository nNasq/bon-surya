-- =====================================================================
--  BON SURYA (PBL) — samakan kata sandi 5 akun staf bawaan menjadi: password123
--  Aman dijalankan berulang. Hanya mengubah username owner/admin/kasir/dapur/pelayan.
--  Memakai ekstensi pgcrypto (bcrypt) agar hash cocok dengan password_verify() PHP.
-- =====================================================================
CREATE EXTENSION IF NOT EXISTS pgcrypto;

UPDATE pbl_users
   SET password = crypt('password123', gen_salt('bf', 10))
 WHERE username IN ('owner', 'admin', 'kasir', 'dapur', 'pelayan');
