
<?php
session_start();

$aksiHalaman = $_GET['aksi'] ?? '';

if ($aksiHalaman === '') {
    header('Content-Type: text/html; charset=utf-8');
} else {
    header('Content-Type: application/json; charset=utf-8');
}
header('X-Content-Type-Options: nosniff');

// Konfigurasi database bisa diatur lewat environment variable di hosting.
// Nilai bawaan di bawah cocok untuk XAMPP lokal.
define('DB_HOST', getenv('DB_HOST') ?: 'localhost');
define('DB_NAME', getenv('DB_NAME') ?: 'tokokelontong');
define('DB_USER', getenv('DB_USER') ?: 'root');
define('DB_PASS', getenv('DB_PASS') ?: '');

const MAX_IMAGE_SIZE = 3 * 1024 * 1024;

// =========================================
// FUNGSI UMUM
// =========================================

function jawab($data, $status = 200) {
    http_response_code($status);

    echo json_encode(
        $data,
        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
    );

    exit;
}

function adminWajib() {
    if (empty($_SESSION['rangga_admin'])) {
        jawab([
            'error' => 'Akses ditolak. Silakan login sebagai admin.'
        ], 403);
    }
}

function wajibPost() {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        jawab([
            'error' => 'Metode permintaan tidak diizinkan.'
        ], 405);
    }
}

function ambilInput() {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (!empty($_POST)) {
            return $_POST;
        }

        $raw = file_get_contents('php://input');

        if ($raw !== '') {
            $data = json_decode($raw, true);

            if (!is_array($data)) {
                jawab([
                    'error' => 'Format data tidak valid.'
                ], 400);
            }

            return $data;
        }
    }

    return [];
}

function validasiTeks($nilai, $maksimal) {
    return strlen((string)$nilai) <= $maksimal;
}

// =========================================
// FUNGSI GAMBAR
// =========================================

function simpanGambar($field = 'gambar') {
    if (
        empty($_FILES[$field]) ||
        $_FILES[$field]['error'] === UPLOAD_ERR_NO_FILE
    ) {
        return null;
    }

    $f = $_FILES[$field];

    if ($f['error'] !== UPLOAD_ERR_OK) {
        jawab([
            'error' => 'Upload foto gagal.'
        ], 400);
    }

    if ($f['size'] > MAX_IMAGE_SIZE) {
        jawab([
            'error' => 'Ukuran foto maksimal 3 MB.'
        ], 400);
    }

    if (!is_uploaded_file($f['tmp_name'])) {
        jawab([
            'error' => 'File foto tidak valid.'
        ], 400);
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($f['tmp_name']);

    $allowed = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp'
    ];

    if (!isset($allowed[$mime])) {
        jawab([
            'error' => 'Format foto harus JPG, PNG, atau WEBP.'
        ], 400);
    }

    if (@getimagesize($f['tmp_name']) === false) {
        jawab([
            'error' => 'File bukan gambar yang valid.'
        ], 400);
    }

    $folder = __DIR__ . '/uploads';

    if (!is_dir($folder) && !mkdir($folder, 0755, true)) {
        jawab([
            'error' => 'Folder uploads gagal dibuat.'
        ], 500);
    }

    $namaFile = bin2hex(random_bytes(16))
        . '.'
        . $allowed[$mime];

    $tujuan = $folder . '/' . $namaFile;

    if (!move_uploaded_file($f['tmp_name'], $tujuan)) {
        jawab([
            'error' => 'Foto gagal disimpan.'
        ], 500);
    }

    return 'uploads/' . $namaFile;
}

function validasiUrlGambar($url) {
    $url = trim((string)$url);

    if ($url === '') {
        return null;
    }

    if (
        strlen($url) > 2000 ||
        !filter_var($url, FILTER_VALIDATE_URL)
    ) {
        jawab([
            'error' => 'Link gambar tidak valid.'
        ], 400);
    }

    $bagian = parse_url($url);
    $skema = strtolower($bagian['scheme'] ?? '');

    if (
        !in_array($skema, ['http', 'https'], true) ||
        empty($bagian['host']) ||
        isset($bagian['user']) ||
        isset($bagian['pass'])
    ) {
        jawab([
            'error' => 'Link gambar harus menggunakan HTTP atau HTTPS.'
        ], 400);
    }

    return $url;
}

// =========================================
// KONEKSI DATABASE
// =========================================

try {
    $db = new PDO(
        'mysql:host=' . DB_HOST .
        ';dbname=' . DB_NAME .
        ';charset=utf8mb4',
        DB_USER,
        DB_PASS,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false
        ]
    );
} catch (Throwable $e) {
    error_log($e->getMessage());

    jawab([
        'error' => 'Koneksi database gagal. Periksa pengaturan database.'
    ], 500);
}

// =========================================
// KONFIGURASI ADMIN
// =========================================

$ADMIN_USERNAME = getenv('ADMIN_USERNAME') ?: 'mofan';
// Password admin awal diambil dari environment variable, tidak ditulis di kode.
$ADMIN_PASSWORD = getenv('ADMIN_PASSWORD') ?: '';

try {
    $cekAdmin = $db->prepare("
        SELECT id
        FROM admins
        WHERE username = ?
        LIMIT 1
    ");

    $cekAdmin->execute([$ADMIN_USERNAME]);

    if (!$cekAdmin->fetch()) {
        if (strlen($ADMIN_PASSWORD) < 10) {
            jawab([
                'error' => 'Akun admin belum ada. Atur environment variable ADMIN_PASSWORD (minimal 10 karakter), lalu muat ulang halaman.'
            ], 500);
        }

        $hash = password_hash(
            $ADMIN_PASSWORD,
            PASSWORD_DEFAULT
        );

        $buatAdmin = $db->prepare("
            INSERT INTO admins (username, password)
            VALUES (?, ?)
        ");

        $buatAdmin->execute([
            $ADMIN_USERNAME,
            $hash
        ]);
    }
} catch (Throwable $e) {
    error_log($e->getMessage());

    jawab([
        'error' => 'Tabel admins belum tersedia atau strukturnya tidak sesuai.'
    ], 500);
}

// =========================================
// KONFIGURASI AKUN PELANGGAN
// =========================================

try {
    $db->exec("
        CREATE TABLE IF NOT EXISTS pelanggan (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            nama VARCHAR(150) NOT NULL,
            username VARCHAR(100) NOT NULL,
            no_hp VARCHAR(20) DEFAULT NULL,
            alamat TEXT,
            password VARCHAR(255) NOT NULL,
            aktif TINYINT(1) NOT NULL DEFAULT 1,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY pelanggan_username (username)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");
} catch (Throwable $e) {
    error_log($e->getMessage());

    jawab([
        'error' => 'Tabel pelanggan belum tersedia atau strukturnya tidak sesuai.'
    ], 500);
}

try {
    $db->exec("
        CREATE TABLE IF NOT EXISTS info_toko (
            id TINYINT UNSIGNED NOT NULL,
            alamat TEXT NOT NULL,
            jam_operasional VARCHAR(255) NOT NULL,
            whatsapp VARCHAR(30) NOT NULL,
            updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");
    $db->exec("
        INSERT IGNORE INTO info_toko (id, alamat, jam_operasional, whatsapp)
        VALUES (1, 'Desa Pucangrejo rt10/rw05 Kecamtan sawahan Kabupaten madiun', 'Buka Setiap Hari', '6285751679462')
    ");
} catch (Throwable $e) {
    error_log($e->getMessage());

    jawab([
        'error' => 'Tabel info toko belum tersedia atau strukturnya tidak sesuai.'
    ], 500);
}

// =========================================
// MEMBACA AKSI
// =========================================

$input = ambilInput();
$aksi = $_GET['aksi'] ?? '';

if ($aksi === '') {
    if (empty($_SESSION['rangga_admin'])) {
        header('Location: index.html');
        exit;
    }

    ?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Dashboard Admin - RANGGA MART</title>
    <link rel="stylesheet" href="style.css">
</head>
<body>
<section id="adminPanel" class="admin-panel">
    <aside class="admin-sidebar">
        <div class="admin-brand">🛒 RANGGA MART<small>Admin Management</small></div>
        <nav class="admin-navigation">
            <span>MENU UTAMA</span>
            <button type="button" class="admin-nav active" data-admin-page="dashboard">📊 Dashboard</button>
            <button type="button" class="admin-nav" data-admin-page="produk">📦 Produk</button>
            <button type="button" class="admin-nav" data-admin-page="pesanan">🧾 Pesanan</button>
            <button type="button" class="admin-nav" data-admin-page="info-toko">🏪 Info Toko</button>
        </nav>
        <button type="button" id="adminLogout" class="admin-logout">Keluar dari Dashboard</button>
    </aside>

    <main class="admin-main">
        <header class="admin-topbar">
            <div><strong>Dashboard Admin</strong><small>Panel Pengelolaan RANGGA MART</small></div>
            <div class="admin-top-actions"><span id="adminName">Administrator</span></div>
        </header>

        <div class="admin-content">
            <section class="admin-page" id="dashboard">
                <div class="admin-page-heading">
                    <div><h2>Ringkasan Toko</h2><p>Pantau aktivitas dan performa toko.</p></div>
                    <button type="button" class="btn primary" data-admin-page="produk">+ Kelola Produk</button>
                </div>
                <div class="stat-grid" id="adminStats"><p>Memuat statistik...</p></div>
                <div class="admin-dashboard-grid">
                    <article class="admin-card sales-card">
                        <div class="sales-card-heading">
                            <div><span class="eyebrow">PERFORMA TOKO</span><h3 id="salesChartTitle">Penjualan Harian</h3></div>
                            <label class="sales-period-control">Periode
                                <select id="salesPeriod" aria-label="Periode grafik penjualan">
                                    <option value="harian">Harian</option>
                                    <option value="bulanan">Bulanan</option>
                                </select>
                            </label>
                            <span class="sales-card-badge">📈 Ringkasan</span>
                        </div>
                        <div id="salesChart" class="sales-chart" role="img" aria-label="Grafik penjualan harian">
                            <p>Memuat grafik penjualan...</p>
                        </div>
                    </article>
                    <article class="admin-card admin-quick-actions">
                        <span class="eyebrow">AKSES CEPAT</span>
                        <h3>Kelola Toko</h3>
                        <button type="button" class="quick-action" data-admin-page="produk"><span>📦</span><span><strong>Daftar Produk</strong><small>Tambah, ubah, dan kelola produk</small></span><b>→</b></button>
                        <button type="button" class="quick-action" data-admin-page="pesanan"><span>🧾</span><span><strong>Pesanan Masuk</strong><small>Periksa dan ubah status pesanan</small></span><b>→</b></button>
                        <button type="button" class="quick-action" data-admin-page="info-toko"><span>🏪</span><span><strong>Informasi Toko</strong><small>Ubah alamat, jam, dan WhatsApp</small></span><b>→</b></button>
                    </article>
                </div>
            </section>

            <section class="admin-page hidden" id="produk">
                <div class="admin-page-heading">
                    <div><h2>Manajemen Produk</h2><p>Kelola barang yang tersedia di RANGGA MART.</p></div>
                    <button type="button" class="btn primary" id="addProductOpen">+ Tambah Produk</button>
                </div>
                <div class="admin-card">
                    <h3>Daftar Produk</h3>
                    <div id="adminProducts">Memuat produk...</div>
                </div>
            </section>

            <section class="admin-page hidden" id="pesanan">
                <div class="admin-page-heading">
                    <div><h2>Manajemen Pesanan</h2><p>Periksa pesanan yang masuk dari pelanggan.</p></div>
                </div>
                <div class="admin-card">
                    <h3>Daftar Pesanan Pelanggan</h3>
                    <div id="adminOrders">Memuat pesanan...</div>
                </div>
            </section>

            <section class="admin-page hidden" id="info-toko">
                <div class="admin-page-heading">
                    <div><h2>Informasi Toko</h2><p>Kelola informasi yang ditampilkan kepada pembeli.</p></div>
                </div>
                <div class="admin-card">
                    <h3>Alamat, Jam Operasional, dan WhatsApp</h3>
                    <form id="storeInfoForm">
                        <label>Alamat Toko<textarea name="alamat" required maxlength="1000"></textarea></label>
                        <label>Jam Operasional<input type="text" name="jam_operasional" required maxlength="255" placeholder="Contoh: Setiap hari, 08.00–21.00"></label>
                        <label>Nomor WhatsApp<input type="tel" name="whatsapp" required maxlength="30" placeholder="Contoh: 6285751679462"></label>
                        <div class="admin-form-actions">
                            <button type="submit" class="btn primary">Simpan Informasi Toko</button>
                            <span id="storeInfoMessage" role="status"></span>
                        </div>
                    </form>
                </div>
            </section>
        </div>
    </main>
</section>

<div class="overlay" id="productModal">
    <div class="modal product-modal">
        <button class="x" type="button" data-close="productModal" aria-label="Tutup">×</button>
        <div class="modal-heading">
            <span class="eyebrow">DATA BARANG</span>
            <h2 id="formTitle">Tambah Produk</h2>
            <p>Lengkapi informasi produk dengan jelas.</p>
        </div>
        <form id="productForm" enctype="multipart/form-data">
            <input type="hidden" name="id">
            <div class="product-form-grid">
                <label>Nama Produk<input type="text" name="nama" required placeholder="Contoh: Beras Premium 5 Kg"></label>
                <label>Kategori<input type="text" name="kategori" required placeholder="Contoh: Sembako"></label>
                <label>Harga Jual<input type="number" name="harga" min="1" required placeholder="75000"></label>
                <label>Satuan<input type="text" name="satuan" required placeholder="pcs, kg, liter, pack"></label>
            </div>
            <label>Deskripsi Produk<textarea name="deskripsi" placeholder="Masukkan deskripsi produk..."></textarea></label>
            <label>Link Gambar Produk<input type="url" name="gambar_url" placeholder="https://contoh.com/gambar.jpg"></label>
            <label>Upload Foto Produk<input type="file" name="gambar" id="productImage" accept="image/jpeg,image/png,image/webp"></label>
            <small class="form-note">Pilih salah satu: link gambar atau upload foto. Maksimal 3 MB.</small>
            <div class="preview-area"><img id="imagePreview" class="image-preview hidden" alt="Pratinjau produk"></div>
            <div class="admin-form-actions">
                <button type="submit" class="btn primary">Simpan Produk</button>
                <button type="button" class="btn light" id="productReset" data-close="productModal">Batal</button>
            </div>
        </form>
    </div>
</div>

<div id="toast" class="toast hidden" role="status"></div>
<script src="app.js"></script>
</body>
</html>
    <?php
    exit;
}

try {

    switch ($aksi) {

        // =====================================
        // INFORMASI TOKO
        // =====================================

        case 'info_toko':

            $info = $db->query("
                SELECT alamat, jam_operasional, whatsapp
                FROM info_toko
                WHERE id = 1
                LIMIT 1
            ")->fetch();

            jawab($info);

        case 'info_toko_simpan':

            wajibPost();
            adminWajib();

            $alamat = trim($input['alamat'] ?? '');
            $jamOperasional = trim($input['jam_operasional'] ?? '');
            $whatsapp = trim($input['whatsapp'] ?? '');
            $jumlahDigitNomor = preg_match_all('/[0-9]/', $whatsapp);

            if (
                $alamat === '' ||
                $jamOperasional === '' ||
                $whatsapp === '' ||
                !preg_match('/^[0-9+\s().-]+$/', $whatsapp) ||
                $jumlahDigitNomor < 8 ||
                $jumlahDigitNomor > 20
            ) {
                jawab([
                    'error' => 'Alamat, jam operasional, dan nomor WhatsApp harus valid.'
                ], 400);
            }

            if (
                !validasiTeks($alamat, 1000) ||
                !validasiTeks($jamOperasional, 255) ||
                !validasiTeks($whatsapp, 30)
            ) {
                jawab([
                    'error' => 'Informasi toko terlalu panjang.'
                ], 400);
            }

            $st = $db->prepare("
                UPDATE info_toko
                SET alamat = ?, jam_operasional = ?, whatsapp = ?
                WHERE id = 1
            ");
            $st->execute([$alamat, $jamOperasional, $whatsapp]);

            jawab([
                'ok' => true,
                'pesan' => 'Informasi toko berhasil disimpan.'
            ]);

        // =====================================
        // AKUN PELANGGAN
        // =====================================

        case 'pelanggan_daftar':

            wajibPost();

            $username = trim($input['username'] ?? '');
            $noHp = trim($input['no_hp'] ?? '');
            $alamat = trim($input['alamat'] ?? '');
            $password = (string)($input['password'] ?? '');

            if ($username === '' || $password === '') {
                jawab(['error' => 'Username dan password wajib diisi.'], 400);
            }

            $nama = trim($input['nama'] ?? '') ?: $username;

            if (!validasiTeks($nama, 150) || !validasiTeks($username, 100) ||
                !validasiTeks($noHp, 20) || !validasiTeks($alamat, 1000) ||
                strlen($password) < 6) {
                jawab(['error' => 'Data registrasi tidak valid atau password kurang dari 6 karakter.'], 400);
            }

            $cek = $db->prepare("SELECT id FROM pelanggan WHERE username = ? LIMIT 1");
            $cek->execute([$username]);

            if ($cek->fetch()) {
                jawab(['error' => 'Username atau email sudah digunakan.'], 409);
            }

            $st = $db->prepare("
                INSERT INTO pelanggan (nama, username, no_hp, alamat, password)
                VALUES (?, ?, ?, ?, ?)
            ");
            $st->execute([
                $nama,
                $username,
                $noHp !== '' ? $noHp : null,
                $alamat !== '' ? $alamat : null,
                password_hash($password, PASSWORD_DEFAULT)
            ]);

            $_SESSION['rangga_pelanggan'] = (int)$db->lastInsertId();

            jawab([
                'ok' => true,
                'nama' => $nama,
                'username' => $username
            ]);

        case 'pelanggan_login':

            wajibPost();

            $username = trim($input['username'] ?? '');
            $password = (string)($input['password'] ?? '');

            if ($username === '' || $password === '') {
                jawab(['error' => 'Username dan password wajib diisi.'], 400);
            }

            $st = $db->prepare("
                SELECT id, nama, username, no_hp, alamat, password
                FROM pelanggan
                WHERE username = ? AND aktif = 1
                LIMIT 1
            ");
            $st->execute([$username]);
            $pelanggan = $st->fetch();

            if (!$pelanggan || !password_verify($password, $pelanggan['password'])) {
                jawab(['error' => 'Username atau password pelanggan salah.'], 401);
            }

            session_regenerate_id(true);
            $_SESSION['rangga_pelanggan'] = (int)$pelanggan['id'];

            jawab([
                'ok' => true,
                'nama' => $pelanggan['nama'],
                'username' => $pelanggan['username'],
                'no_hp' => $pelanggan['no_hp'],
                'alamat' => $pelanggan['alamat']
            ]);

        case 'pelanggan_status':

            if (empty($_SESSION['rangga_pelanggan'])) {
                jawab(['login' => false]);
            }

            $st = $db->prepare("
                SELECT id, nama, username, no_hp, alamat
                FROM pelanggan
                WHERE id = ? AND aktif = 1
                LIMIT 1
            ");
            $st->execute([$_SESSION['rangga_pelanggan']]);
            $pelanggan = $st->fetch();

            if (!$pelanggan) {
                unset($_SESSION['rangga_pelanggan']);
                jawab(['login' => false]);
            }

            jawab([
                'login' => true,
                'nama' => $pelanggan['nama'],
                'username' => $pelanggan['username'],
                'no_hp' => $pelanggan['no_hp'],
                'alamat' => $pelanggan['alamat']
            ]);

        case 'pelanggan_profil_simpan':

            wajibPost();

            if (empty($_SESSION['rangga_pelanggan'])) {
                jawab(['error' => 'Silakan login untuk mengubah profil.'], 401);
            }

            $nama = trim($input['nama'] ?? '');
            $noHp = trim($input['no_hp'] ?? '');
            $alamat = trim($input['alamat'] ?? '');

            if ($nama === '' || $noHp === '' || $alamat === '') {
                jawab(['error' => 'Nama, nomor WhatsApp, dan alamat wajib diisi.'], 400);
            }

            if (!validasiTeks($nama, 150) || !validasiTeks($noHp, 20) || !validasiTeks($alamat, 1000)) {
                jawab(['error' => 'Data profil terlalu panjang.'], 400);
            }

            $st = $db->prepare("
                UPDATE pelanggan
                SET nama = ?, no_hp = ?, alamat = ?
                WHERE id = ? AND aktif = 1
            ");
            $st->execute([$nama, $noHp, $alamat, $_SESSION['rangga_pelanggan']]);

            if ($st->rowCount() === 0) {
                $cek = $db->prepare("SELECT id FROM pelanggan WHERE id = ? AND aktif = 1 LIMIT 1");
                $cek->execute([$_SESSION['rangga_pelanggan']]);

                if (!$cek->fetch()) {
                    unset($_SESSION['rangga_pelanggan']);
                    jawab(['error' => 'Akun pelanggan tidak ditemukan. Silakan login kembali.'], 401);
                }
            }

            $st = $db->prepare("SELECT username FROM pelanggan WHERE id = ? LIMIT 1");
            $st->execute([$_SESSION['rangga_pelanggan']]);
            $username = $st->fetchColumn();

            jawab([
                'ok' => true,
                'nama' => $nama,
                'username' => $username,
                'no_hp' => $noHp,
                'alamat' => $alamat
            ]);

        case 'pelanggan_logout':

            wajibPost();
            unset($_SESSION['rangga_pelanggan']);
            session_regenerate_id(true);
            jawab(['ok' => true]);

        // =====================================
        // MEMBUAT ADMIN
        // =====================================

        case 'buat_admin':

            wajibPost();
            adminWajib();

            $username = trim($input['username'] ?? '');
            $password = (string)($input['password'] ?? '');

            if ($username === '' || $password === '') {
                jawab([
                    'error' => 'Username dan password wajib diisi.'
                ], 400);
            }

            if (strlen($password) < 10) {
                jawab([
                    'error' => 'Password minimal 10 karakter.'
                ], 400);
            }

            $hash = password_hash($password, PASSWORD_DEFAULT);

            $st = $db->prepare("
                INSERT INTO admins (username, password)
                VALUES (?, ?)
            ");

            $st->execute([$username, $hash]);

            jawab([
                'ok' => true,
                'pesan' => 'Admin berhasil dibuat.'
            ]);

        // =====================================
        // MENAMPILKAN SEMUA PRODUK AKTIF
        // =====================================

        case 'produk':

            $st = $db->query("
                SELECT
                    id,
                    nama,
                    kategori,
                    harga,
                    satuan,
                    deskripsi,
                    gambar
                FROM produk
                WHERE aktif = 1
                ORDER BY id DESC
            ");

            // Hasil berupa array JSON untuk app.js
            jawab($st->fetchAll());

        // =====================================
        // MENYIMPAN PESANAN
        // =====================================

        case 'pesan':

            wajibPost();

            $nama = trim($input['nama'] ?? '');
            $hp = trim($input['no_hp'] ?? '') ?: '-';
            $alamat = trim($input['alamat'] ?? '');
            $catatan = trim($input['catatan'] ?? '');
            $items = $input['items'] ?? [];

            if (!empty($_SESSION['rangga_pelanggan'])) {
                $pelangganSt = $db->prepare("
                    SELECT nama, no_hp, alamat
                    FROM pelanggan
                    WHERE id = ? AND aktif = 1
                    LIMIT 1
                ");
                $pelangganSt->execute([$_SESSION['rangga_pelanggan']]);
                $pelanggan = $pelangganSt->fetch();

                if (!$pelanggan) {
                    unset($_SESSION['rangga_pelanggan']);
                    jawab(['error' => 'Sesi pelanggan tidak valid. Silakan login kembali.'], 401);
                }

                $nama = $pelanggan['nama'];
                $hp = trim($pelanggan['no_hp'] ?? '') ?: '-';
                $alamat = $pelanggan['alamat'] ?? '';
            }

            if ($nama === '' || $alamat === '') {
                jawab([
                    'error' => 'Nama dan alamat wajib diisi.'
                ], 400);
            }

            if (
                !validasiTeks($nama, 150) ||
                !validasiTeks($hp, 20) ||
                !validasiTeks($alamat, 1000) ||
                !validasiTeks($catatan, 1000)
            ) {
                jawab([
                    'error' => 'Data pelanggan terlalu panjang.'
                ], 400);
            }

            if (
                !is_array($items) ||
                count($items) < 1 ||
                count($items) > 50
            ) {
                jawab([
                    'error' => 'Daftar barang tidak valid.'
                ], 400);
            }

            // Menggabungkan barang dengan ID sama
            $daftarJumlah = [];

            foreach ($items as $it) {
                if (!is_array($it)) {
                    jawab([
                        'error' => 'Data barang tidak valid.'
                    ], 400);
                }

                $id = filter_var(
                    $it['id'] ?? null,
                    FILTER_VALIDATE_INT
                );

                $jumlah = filter_var(
                    $it['jumlah'] ?? null,
                    FILTER_VALIDATE_INT
                );

                if (
                    !$id ||
                    !$jumlah ||
                    $jumlah < 1 ||
                    $jumlah > 999
                ) {
                    jawab([
                        'error' => 'ID atau jumlah barang tidak valid.'
                    ], 400);
                }

                if (!isset($daftarJumlah[$id])) {
                    $daftarJumlah[$id] = 0;
                }

                $daftarJumlah[$id] += $jumlah;

                if ($daftarJumlah[$id] > 999) {
                    jawab([
                        'error' => 'Jumlah satu barang maksimal 999.'
                    ], 400);
                }
            }

            $baris = [];
            $total = 0;

            $db->beginTransaction();

            foreach ($daftarJumlah as $id => $jumlah) {

                $st = $db->prepare("
                    SELECT id, nama, harga, satuan
                    FROM produk
                    WHERE id = ? AND aktif = 1
                    FOR UPDATE
                ");

                $st->execute([$id]);
                $p = $st->fetch();

                if (!$p) {
                    throw new RuntimeException(
                        'Ada produk yang sudah tidak tersedia. Muat ulang halaman.'
                    );
                }

                $harga = (int)$p['harga'];
                $subtotalItem = $harga * $jumlah;

                $total += $subtotalItem;

                if ($total > 999999999999) {
                    throw new RuntimeException(
                        'Total pesanan terlalu besar.'
                    );
                }

                $baris[] = [
                    'produk' => $p,
                    'jumlah' => $jumlah,
                    'subtotal' => $subtotalItem
                ];
            }

            $kode = 'RGS'
                . date('ymd')
                . strtoupper(bin2hex(random_bytes(3)));

           $st = $db->prepare("
    INSERT INTO pesanan
    (
        kode,
        nama_pelanggan,
        no_hp,
        alamat,
        catatan,
        total
    )
    VALUES (?, ?, ?, ?, ?, ?)
");

         $st->execute([
    $kode,
    $nama,
    $hp,
    $alamat,
    $catatan,
    $total
]);

            $pesananId = (int)$db->lastInsertId();

           $stItem = $db->prepare("
    INSERT INTO pesanan_item
    (
        pesanan_id,
        produk_id,
        nama_produk,
        harga,
        jumlah,
        subtotal
    )
    VALUES (?, ?, ?, ?, ?, ?)
");

            foreach ($baris as $b) {
                $p = $b['produk'];

             $stItem->execute([
    $pesananId,
    $p['id'],
    $p['nama'],
    $p['harga'],
    $b['jumlah'],
    $b['subtotal']
]);
            }

            $db->commit();

            jawab([
                'ok' => true,
                'pesan' => 'Pesanan berhasil disimpan.',
                'id' => $pesananId,
                'kode' => $kode,
                'total' => $total
            ]);

        // =====================================
        // LOGIN ADMIN
        // =====================================

        case 'admin_login':

            wajibPost();

            $username = trim($input['username'] ?? '');
            $password = (string)($input['password'] ?? '');

            if ($username === '' || $password === '') {
                jawab([
                    'error' => 'Username dan password wajib diisi.'
                ], 400);
            }

            $st = $db->prepare("
                SELECT id, username, password
                FROM admins
                WHERE username = ?
                LIMIT 1
            ");

            $st->execute([$username]);
            $admin = $st->fetch();

            if (
                !$admin ||
                !password_verify($password, $admin['password'])
            ) {
                jawab([
                    'error' => 'Username atau password admin salah.'
                ], 401);
            }

            session_regenerate_id(true);

            $_SESSION['rangga_admin'] = $admin['id'];

            jawab([
                'ok' => true,
                'username' => $admin['username']
            ]);

        // =====================================
        // LOGOUT ADMIN
        // =====================================

        case 'admin_logout':

            wajibPost();
            adminWajib();

            unset($_SESSION['rangga_admin']);

            session_regenerate_id(true);

            jawab([
                'ok' => true
            ]);

        // =====================================
        // DATA DASHBOARD ADMIN
        // =====================================

        case 'admin_data':

            adminWajib();

            $periodeGrafik = $_GET['periode'] ?? 'harian';
            if (!in_array($periodeGrafik, ['harian', 'bulanan'], true)) {
                jawab(['error' => 'Periode grafik tidak valid.'], 400);
            }

            $produk = $db->query("
    SELECT *
    FROM produk
    WHERE aktif = 1
    ORDER BY id DESC
")->fetchAll();

            $pesanan = $db->query("
                SELECT *
                FROM pesanan
                ORDER BY id DESC
            ")->fetchAll();

            $items = $db->query("
                SELECT *
                FROM pesanan_item
                ORDER BY id ASC
            ")->fetchAll();

            // Menggabungkan detail barang dengan pesanan
            $kelompok = [];

            foreach ($items as $i) {
                $kelompok[$i['pesanan_id']][] = $i;
            }

            foreach ($pesanan as &$p) {
                $p['items'] = $kelompok[$p['id']] ?? [];
            }

            unset($p);

            $jumlahProduk = $db->query("
                SELECT COUNT(*)
                FROM produk
                WHERE aktif = 1
            ")->fetchColumn();

            $jumlahPesanan = $db->query("
                SELECT COUNT(*)
                FROM pesanan
                WHERE status = 'Selesai'
            ")->fetchColumn();

            $omzet = $db->query("
                SELECT COALESCE(SUM(total), 0)
                FROM pesanan
                WHERE status = 'Selesai'
            ")->fetchColumn();

            $barangTerjual = $db->query("
                SELECT COALESCE(SUM(pi.jumlah), 0)
                FROM pesanan_item pi
                INNER JOIN pesanan p
                    ON p.id = pi.pesanan_id
                WHERE p.status = 'Selesai'
            ")->fetchColumn();

            $jumlahStatus = $db->query("
                SELECT status, COUNT(*) AS jumlah
                FROM pesanan
                GROUP BY status
            ")->fetchAll();

            $produkTerlaris = $db->query("
                SELECT
                    pi.produk_id,
                    pi.nama_produk,
                    SUM(pi.jumlah) AS jumlah_terjual,
                    SUM(pi.subtotal) AS total_penjualan
                FROM pesanan_item pi
                INNER JOIN pesanan p
                    ON p.id = pi.pesanan_id
                WHERE p.status = 'Selesai'
                GROUP BY pi.produk_id, pi.nama_produk
                ORDER BY jumlah_terjual DESC
                LIMIT 5
            ")->fetchAll();

            $penjualanKategori = $db->query("
                SELECT
                    pr.kategori,
                    SUM(pi.jumlah) AS jumlah_terjual,
                    SUM(pi.subtotal) AS total_penjualan
                FROM pesanan_item pi
                INNER JOIN pesanan p
                    ON p.id = pi.pesanan_id
                INNER JOIN produk pr
                    ON pr.id = pi.produk_id
                WHERE p.status = 'Selesai'
                GROUP BY pr.kategori
                ORDER BY total_penjualan DESC
            ")->fetchAll();

            if ($periodeGrafik === 'bulanan') {
                $ekspresiPeriode = "DATE_FORMAT(created_at, '%Y-%m')";
                $filterPeriode = "created_at >= DATE_SUB(DATE_FORMAT(CURDATE(), '%Y-%m-01'), INTERVAL 11 MONTH)";
            } else {
                $ekspresiPeriode = "DATE(created_at)";
                $filterPeriode = "created_at >= DATE_SUB(CURDATE(), INTERVAL 6 DAY)";
            }

            $penjualanGrafikDb = $db->query("
                SELECT
                    {$ekspresiPeriode} AS periode,
                    COALESCE(SUM(total), 0) AS total,
                    COUNT(*) AS jumlah_pesanan
                FROM pesanan
                WHERE status = 'Selesai'
                    AND {$filterPeriode}
                    AND created_at < DATE_ADD(CURDATE(), INTERVAL 1 DAY)
                GROUP BY periode
                ORDER BY periode ASC
            ")->fetchAll();

            $penjualanPerPeriode = [];
            foreach ($penjualanGrafikDb as $barisPenjualan) {
                $penjualanPerPeriode[$barisPenjualan['periode']] = [
                    'total' => (int)$barisPenjualan['total'],
                    'jumlah_pesanan' => (int)$barisPenjualan['jumlah_pesanan']
                ];
            }

            $grafikPenjualan = [];
            $tanggalDb = new DateTimeImmutable((string)$db->query("SELECT CURDATE()")->fetchColumn());

            if ($periodeGrafik === 'bulanan') {
                $bulanAwal = $tanggalDb->modify('first day of this month')->modify('-11 months');
                for ($offset = 0; $offset < 12; $offset++) {
                    $periode = $bulanAwal->modify('+' . $offset . ' months')->format('Y-m');
                    $grafikPenjualan[] = [
                        'periode' => $periode,
                        'total' => $penjualanPerPeriode[$periode]['total'] ?? 0,
                        'jumlah_pesanan' => $penjualanPerPeriode[$periode]['jumlah_pesanan'] ?? 0
                    ];
                }
            } else {
                for ($offset = 6; $offset >= 0; $offset--) {
                    $periode = $tanggalDb->modify('-' . $offset . ' days')->format('Y-m-d');
                    $grafikPenjualan[] = [
                        'periode' => $periode,
                        'total' => $penjualanPerPeriode[$periode]['total'] ?? 0,
                        'jumlah_pesanan' => $penjualanPerPeriode[$periode]['jumlah_pesanan'] ?? 0
                    ];
                }
            }

            jawab([
                'produk' => $produk,
                'pesanan' => $pesanan,
                'info_toko' => $db->query("
                    SELECT alamat, jam_operasional, whatsapp
                    FROM info_toko
                    WHERE id = 1
                    LIMIT 1
                ")->fetch(),
                'statistik' => [
                    'jumlah_produk' => (int)$jumlahProduk,
                    'jumlah_pesanan' => (int)$jumlahPesanan,
                    'omzet' => (int)$omzet,
                    'barang_terjual' => (int)$barangTerjual,
                    'jumlah_status' => $jumlahStatus,
                    'produk_terlaris' => $produkTerlaris,
                    'penjualan_kategori' => $penjualanKategori,
                    'penjualan_periode' => $grafikPenjualan,
                    'periode_grafik' => $periodeGrafik
                ]
            ]);

        // =====================================
        // TAMBAH DAN EDIT PRODUK
        // =====================================

        case 'produk_simpan':

            wajibPost();
            adminWajib();

            $id = (int)($input['id'] ?? 0);

            $nama = trim($input['nama'] ?? '');
            $kategori = trim($input['kategori'] ?? '');
            $satuan = trim($input['satuan'] ?? 'pcs');
            $deskripsi = trim($input['deskripsi'] ?? '');

            $hargaInput = $input['harga'] ?? 0;

            if (
                !is_numeric($hargaInput) ||
                (float)$hargaInput < 1 ||
                (float)$hargaInput > 999999999
            ) {
                jawab([
                    'error' => 'Harga produk tidak valid.'
                ], 400);
            }

            $harga = (int)$hargaInput;

            if (
                $nama === '' ||
                $kategori === '' ||
                $satuan === ''
            ) {
                jawab([
                    'error' => 'Nama, kategori, dan satuan wajib diisi.'
                ], 400);
            }

            if (
                !validasiTeks($nama, 150) ||
                !validasiTeks($kategori, 100) ||
                !validasiTeks($satuan, 50) ||
                !validasiTeks($deskripsi, 5000)
            ) {
                jawab([
                    'error' => 'Data produk terlalu panjang.'
                ], 400);
            }

            // Gambar bisa berupa URL atau file upload
            $gambarUrl = validasiUrlGambar(
                $input['gambar_url'] ?? ''
            );

            $adaUpload =
                !empty($_FILES['gambar']) &&
                $_FILES['gambar']['error'] !== UPLOAD_ERR_NO_FILE;

            if ($adaUpload && $gambarUrl) {
                jawab([
                    'error' => 'Pilih upload foto atau link foto, jangan keduanya.'
                ], 400);
            }

            $gambarUpload = simpanGambar('gambar');

            $gambarBaru = $gambarUpload ?: $gambarUrl;

            if ($id > 0) {

                $cek = $db->prepare("
                    SELECT id
                    FROM produk
                    WHERE id = ?
                    LIMIT 1
                ");

                $cek->execute([$id]);

                if (!$cek->fetch()) {
                    jawab([
                        'error' => 'Produk tidak ditemukan.'
                    ], 404);
                }

                if ($gambarBaru !== null) {
                    $st = $db->prepare("
                        UPDATE produk
                        SET
                            nama = ?,
                            kategori = ?,
                            harga = ?,
                            satuan = ?,
                            deskripsi = ?,
                            gambar = ?,
                            aktif = 1
                        WHERE id = ?
                    ");

                    $st->execute([
                        $nama,
                        $kategori,
                        $harga,
                        $satuan,
                        $deskripsi,
                        $gambarBaru,
                        $id
                    ]);
                } else {
                    $st = $db->prepare("
                        UPDATE produk
                        SET
                            nama = ?,
                            kategori = ?,
                            harga = ?,
                            satuan = ?,
                            deskripsi = ?,
                            aktif = 1
                        WHERE id = ?
                    ");

                    $st->execute([
                        $nama,
                        $kategori,
                        $harga,
                        $satuan,
                        $deskripsi,
                        $id
                    ]);
                }

            } else {

                $st = $db->prepare("
                    INSERT INTO produk
                    (
                        nama,
                        kategori,
                        harga,
                        satuan,
                        deskripsi,
                        gambar,
                        aktif
                    )
                    VALUES (?, ?, ?, ?, ?, ?, 1)
                ");

                $st->execute([
                    $nama,
                    $kategori,
                    $harga,
                    $satuan,
                    $deskripsi,
                    $gambarBaru
                ]);
            }

            jawab([
                'ok' => true,
                'pesan' => 'Produk berhasil disimpan.',
                'gambar' => $gambarBaru
            ]);

        // =====================================
        // HAPUS / NONAKTIFKAN PRODUK
        // =====================================

        case 'produk_hapus':

            wajibPost();
            adminWajib();

            $id = (int)($input['id'] ?? 0);

            if ($id < 1) {
                jawab([
                    'error' => 'ID produk tidak valid.'
                ], 400);
            }

            $st = $db->prepare("
                UPDATE produk
                SET aktif = 0
                WHERE id = ? AND aktif = 1
            ");

            $st->execute([$id]);

            if ($st->rowCount() === 0) {
                jawab([
                    'error' => 'Produk tidak ditemukan atau sudah dinonaktifkan.'
                ], 404);
            }

            jawab([
                'ok' => true,
                'pesan' => 'Produk berhasil dinonaktifkan.'
            ]);

        // =====================================
        // MENGUBAH STATUS PESANAN
        // =====================================

        case 'pesanan_status':

            wajibPost();
            adminWajib();

            $id = (int)($input['id'] ?? 0);
            $status = $input['status'] ?? '';

            $valid = [
                'Baru',
                'Diproses',
                'Diantar',
                'Selesai',
                'Dibatalkan'
            ];

            if (
                $id < 1 ||
                !in_array($status, $valid, true)
            ) {
                jawab([
                    'error' => 'ID atau status pesanan tidak valid.'
                ], 400);
            }

            $st = $db->prepare("
                UPDATE pesanan
                SET status = ?
                WHERE id = ?
            ");

            $st->execute([
                $status,
                $id
            ]);

            if ($st->rowCount() === 0) {
                $cek = $db->prepare("
                    SELECT id
                    FROM pesanan
                    WHERE id = ?
                ");

                $cek->execute([$id]);

                if (!$cek->fetch()) {
                    jawab([
                        'error' => 'Pesanan tidak ditemukan.'
                    ], 404);
                }
            }

            jawab([
                'ok' => true,
                'pesan' => 'Status pesanan berhasil diperbarui.'
            ]);

        // =====================================
        // AKSI TIDAK DIKENALI
        // =====================================

        default:

            jawab([
                'error' => 'Aksi tidak ditemukan.'
            ], 404);
    }

} catch (Throwable $e) {

    if (
        isset($db) &&
        $db->inTransaction()
    ) {
        $db->rollBack();
    }

    error_log($e->getMessage());

    $pesan = $e instanceof RuntimeException
        ? $e->getMessage()
        : 'Terjadi kesalahan pada server. Periksa struktur tabel database dan log PHP.';

    jawab([
        'error' => $pesan
    ], 500);
}
