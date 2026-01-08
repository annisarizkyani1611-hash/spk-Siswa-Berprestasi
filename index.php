<?php
session_start();
error_reporting(E_ALL ^ E_NOTICE);

// --- 1. KONEKSI DATABASE ---
$host = 'localhost';
$user = 'sawsekolah';
$pass = 'qwerty9501'; 
$db   = 'sawsekolah';

$conn = new mysqli($host, $user, $pass, $db);
if ($conn->connect_error) die("Koneksi Database Gagal: " . $conn->connect_error);

// --- 2. LOGIC HANDLERS ---

// Login
if (isset($_POST['login'])) {
    $u = $conn->real_escape_string($_POST['username']);
    $p = $conn->real_escape_string($_POST['password']);
    $cek = $conn->query("SELECT * FROM users WHERE username='$u' AND password='$p'");
    if ($cek->num_rows > 0) {
        $_SESSION['admin'] = $cek->fetch_assoc();
        $_SESSION['flash'] = ['type' => 'success', 'msg' => 'Login Berhasil! Selamat Datang.'];
        header("Location: index.php");
        exit();
    } else {
        $error = "Username atau Password salah!";
    }
}

// Logout
if (isset($_GET['act']) && $_GET['act'] == 'logout') {
    session_destroy();
    header("Location: index.php");
    exit();
}

// Simpan Kriteria
if (isset($_POST['simpan_kriteria'])) {
    $id = $_POST['id'];
    $kode = $conn->real_escape_string($_POST['kode']);
    $nama = $conn->real_escape_string($_POST['nama']);
    $attr = $_POST['atribut'];
    $bobot = floatval($_POST['bobot']);
    
    if ($id) {
        $conn->query("UPDATE kriteria SET kode='$kode', nama='$nama', atribut='$attr', bobot='$bobot' WHERE id='$id'");
    } else {
        $conn->query("INSERT INTO kriteria (kode, nama, atribut, bobot) VALUES ('$kode', '$nama', '$attr', '$bobot')");
    }
    $_SESSION['flash'] = ['type' => 'success', 'msg' => 'Data Kriteria berhasil disimpan.'];
    header("Location: index.php?page=kriteria");
    exit();
}

// Simpan Siswa & Nilai
if (isset($_POST['simpan_siswa'])) {
    $id = $_POST['id'];
    $nisn = $conn->real_escape_string($_POST['nisn']);
    $nama = $conn->real_escape_string($_POST['nama']);
    $kelas = $conn->real_escape_string($_POST['kelas']);
    
    if ($id) {
        $conn->query("UPDATE siswa SET nisn='$nisn', nama_siswa='$nama', kelas='$kelas' WHERE id='$id'");
        $siswa_id = $id;
    } else {
        $conn->query("INSERT INTO siswa (nisn, nama_siswa, kelas) VALUES ('$nisn', '$nama', '$kelas')");
        $siswa_id = $conn->insert_id;
    }

    $conn->query("DELETE FROM nilai WHERE id_siswa='$siswa_id'");
    
    $kriteria = $conn->query("SELECT id FROM kriteria");
    while($k = $kriteria->fetch_assoc()) {
        $val = isset($_POST['nilai_'.$k['id']]) ? floatval($_POST['nilai_'.$k['id']]) : 0;
        $conn->query("INSERT INTO nilai (id_siswa, id_kriteria, nilai) VALUES ('$siswa_id', '".$k['id']."', '$val')");
    }
    $_SESSION['flash'] = ['type' => 'success', 'msg' => 'Data Siswa berhasil disimpan.'];
    header("Location: index.php?page=siswa");
    exit();
}

// Hapus Satuan
if (isset($_GET['act']) && $_GET['act'] == 'hapus') {
    $tabel = $_GET['tabel'];
    $id = intval($_GET['id']);
    if($tabel == 'siswa') {
        $conn->query("DELETE FROM siswa WHERE id='$id'");
        $conn->query("DELETE FROM nilai WHERE id_siswa='$id'");
        $_SESSION['flash'] = ['type' => 'success', 'msg' => 'Siswa berhasil dihapus.'];
        header("Location: index.php?page=siswa");
    } elseif($tabel == 'kriteria') {
        $conn->query("DELETE FROM kriteria WHERE id='$id'");
        $conn->query("DELETE FROM nilai WHERE id_kriteria='$id'");
        $_SESSION['flash'] = ['type' => 'success', 'msg' => 'Kriteria berhasil dihapus.'];
        header("Location: index.php?page=kriteria");
    }
    exit();
}

// Hapus Massal
if (isset($_POST['hapus_massal_siswa'])) {
    if (!empty($_POST['pilih_siswa'])) {
        $ids = $_POST['pilih_siswa'];
        $count = 0;
        foreach ($ids as $id) {
            $id = intval($id); 
            $conn->query("DELETE FROM siswa WHERE id='$id'");
            $conn->query("DELETE FROM nilai WHERE id_siswa='$id'");
            $count++;
        }
        $_SESSION['flash'] = ['type' => 'success', 'msg' => "$count Data siswa berhasil dihapus sekaligus."];
    } else {
        $_SESSION['flash'] = ['type' => 'warning', 'msg' => "Tidak ada data yang dipilih."];
    }
    header("Location: index.php?page=siswa");
    exit();
}

// Export CSV
if (isset($_GET['act']) && $_GET['act'] == 'export_csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename=Data_Siswa_SPK.csv');
    $output = fopen('php://output', 'w');
    
    $header = ['NISN', 'Nama Siswa', 'Kelas'];
    $kriteria_list = [];
    $q_k = $conn->query("SELECT * FROM kriteria ORDER BY kode ASC");
    while($k = $q_k->fetch_assoc()) {
        $header[] = $k['nama']; 
        $kriteria_list[] = $k['id'];
    }
    fputcsv($output, $header);

    $q_s = $conn->query("SELECT * FROM siswa ORDER BY id DESC");
    while($s = $q_s->fetch_assoc()) {
        $row = [$s['nisn'], $s['nama_siswa'], $s['kelas']];
        foreach($kriteria_list as $kid) {
            $v = $conn->query("SELECT nilai FROM nilai WHERE id_siswa='".$s['id']."' AND id_kriteria='".$kid."'")->fetch_assoc();
            $row[] = $v ? $v['nilai'] : 0;
        }
        fputcsv($output, $row);
    }
    fclose($output);
    exit();
}

// Import CSV
if (isset($_POST['import_csv'])) {
    if(isset($_FILES['file_csv']) && $_FILES['file_csv']['error'] == 0) {
        $file = $_FILES['file_csv']['tmp_name'];
        $handle = fopen($file, "r");
        fgetcsv($handle); 
        
        $kriteria_ids = [];
        $q_k = $conn->query("SELECT id FROM kriteria ORDER BY kode ASC");
        while($k = $q_k->fetch_assoc()) $kriteria_ids[] = $k['id'];

        $success_count = 0;
        while (($data = fgetcsv($handle, 1000, ",")) !== FALSE) {
            if(count($data) < 3) continue; 

            $nisn = $conn->real_escape_string($data[0]);
            $nama = $conn->real_escape_string($data[1]);
            $kelas = $conn->real_escape_string($data[2]);

            $conn->query("INSERT INTO siswa (nisn, nama_siswa, kelas) VALUES ('$nisn', '$nama', '$kelas')");
            $siswa_id = $conn->insert_id;

            $index_csv = 3;
            foreach($kriteria_ids as $kid) {
                $nilai = isset($data[$index_csv]) ? floatval($data[$index_csv]) : 0;
                $conn->query("INSERT INTO nilai (id_siswa, id_kriteria, nilai) VALUES ('$siswa_id', '$kid', '$nilai')");
                $index_csv++;
            }
            $success_count++;
        }
        fclose($handle);
        $_SESSION['flash'] = ['type' => 'success', 'msg' => "$success_count Data berhasil diimport!"];
        header("Location: index.php?page=siswa");
    } else {
        $_SESSION['flash'] = ['type' => 'error', 'msg' => "Gagal mengupload file."];
        header("Location: index.php?page=siswa");
    }
    exit();
}

// --- 3. FUNGSI SPK SAW ---
function hitungSAW($conn) {
    $kriteria = [];
    $q = $conn->query("SELECT * FROM kriteria");
    while($r = $q->fetch_assoc()) $kriteria[] = $r;

    $siswa = [];
    $nilai_matrix = [];
    $q_s = $conn->query("SELECT * FROM siswa");
    while($s = $q_s->fetch_assoc()) {
        $siswa[$s['id']] = $s;
        foreach($kriteria as $k) {
            $n = $conn->query("SELECT nilai FROM nilai WHERE id_siswa='".$s['id']."' AND id_kriteria='".$k['id']."'")->fetch_assoc();
            $nilai_matrix[$s['id']][$k['id']] = $n ? floatval($n['nilai']) : 0;
        }
    }

    if(empty($siswa)) return [];

    $minmax = [];
    foreach($kriteria as $k) {
        $temp_arr = [];
        foreach($siswa as $s_id => $val) {
            $temp_arr[] = $nilai_matrix[$s_id][$k['id']];
        }
        $minmax[$k['id']]['min'] = empty($temp_arr) ? 0 : min($temp_arr);
        $minmax[$k['id']]['max'] = empty($temp_arr) ? 0 : max($temp_arr);
    }

    $hasil = [];
    foreach($siswa as $s_id => $s) {
        $poin = 0;
        foreach($kriteria as $k) {
            $val = $nilai_matrix[$s_id][$k['id']];
            $idk = $k['id'];
            $normalisasi = 0;

            if($k['atribut'] == 'benefit') {
                $max = $minmax[$idk]['max'];
                $normalisasi = ($max != 0) ? $val / $max : 0;
            } else {
                $min = $minmax[$idk]['min'];
                $normalisasi = ($val != 0) ? $min / $val : 0;
            }
            
            $poin += $normalisasi * $k['bobot'];
        }
        $s['nilai_akhir'] = number_format($poin, 4);
        $hasil[] = $s;
    }

    usort($hasil, function($a, $b) {
        return $b['nilai_akhir'] <=> $a['nilai_akhir'];
    });

    return $hasil;
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>SPK Siswa Berprestasi</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;600&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.datatables.net/1.13.4/css/dataTables.bootstrap5.min.css">
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>

    <style>
        body { font-family: 'Poppins', sans-serif; background-color: #f0fdf4; color: #333; }
        .navbar { background-color: #fff; box-shadow: 0 4px 15px rgba(0,0,0,0.03); }
        .navbar-brand { font-weight: 700; color: #059669 !important; letter-spacing: -0.5px; }
        .nav-link { color: #6b7280; font-weight: 500; transition: 0.3s; }
        .nav-link.active, .nav-link:hover { color: #059669 !important; }
        .card { border: none; border-radius: 15px; box-shadow: 0 5px 20px rgba(0,0,0,0.03); }
        .card-header { background: #fff; border-bottom: 1px solid #f3f4f6; padding: 1.5rem; border-radius: 15px 15px 0 0 !important; }
        .btn-primary { background: #10b981; border: none; }
        .btn-primary:hover { background: #059669; }
        .badge-rank-1 { background: #fbbf24; color: #78350f; box-shadow: 0 2px 5px rgba(251, 191, 36, 0.5); }
        .badge-rank-2 { background: #9ca3af; color: #1f2937; }
        .badge-rank-3 { background: #d97706; color: #fffbeb; }
        .page-item.active .page-link { background-color: #10b981; border-color: #10b981; }
        /* Style Tabel Custom */
        .table-custom th { vertical-align: middle; }
    </style>
</head>
<body>

<?php if(isset($_SESSION['flash'])): ?>
    <script>
        Swal.fire({
            icon: '<?= $_SESSION['flash']['type'] ?>',
            title: 'Pemberitahuan',
            text: '<?= $_SESSION['flash']['msg'] ?>',
            timer: 3000,
            showConfirmButton: false
        });
    </script>
    <?php unset($_SESSION['flash']); ?>
<?php endif; ?>

<?php if (!isset($_SESSION['admin'])): ?>
    <div class="container d-flex justify-content-center align-items-center min-vh-100">
        <div class="card login-box shadow-lg p-4" style="width: 400px;">
            <div class="text-center mb-4">
                <i class="fas fa-school fa-3x text-success mb-3"></i>
                <h4 class="fw-bold">SPK Sekolah</h4>
                <p class="text-muted small">Silakan login untuk mengakses sistem</p>
            </div>
            <?php if(isset($error)): ?>
                <div class="alert alert-danger py-2 text-center small"><?= $error ?></div>
            <?php endif; ?>
            <form method="POST">
                <div class="form-floating mb-3">
                    <input type="text" name="username" class="form-control" id="floatingInput" placeholder="Username" required>
                    <label for="floatingInput">Username</label>
                </div>
                <div class="form-floating mb-4">
                    <input type="password" name="password" class="form-control" id="floatingPassword" placeholder="Password" required>
                    <label for="floatingPassword">Password</label>
                </div>
                <button type="submit" name="login" class="btn btn-primary w-100 py-2 fw-bold">Masuk Sistem</button>
            </form>
        </div>
    </div>

<?php else: ?>
    <?php $page = isset($_GET['page']) ? $_GET['page'] : 'dashboard'; ?>

    <nav class="navbar navbar-expand-lg sticky-top mb-4 py-3">
        <div class="container">
            <a class="navbar-brand" href="index.php"><i class="fas fa-graduation-cap me-2"></i>SISPRESTASI</a>
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navMain">
                <span class="navbar-toggler-icon"></span>
            </button>
            <div class="collapse navbar-collapse" id="navMain">
                <ul class="navbar-nav ms-auto gap-2">
                    <li class="nav-item"><a class="nav-link <?= $page=='dashboard'?'active':'' ?>" href="index.php?page=dashboard">Dashboard</a></li>
                    <li class="nav-item"><a class="nav-link <?= $page=='kriteria'?'active':'' ?>" href="index.php?page=kriteria">Kriteria</a></li>
                    <li class="nav-item"><a class="nav-link <?= $page=='siswa'?'active':'' ?>" href="index.php?page=siswa">Data Siswa</a></li>
                    <li class="nav-item"><a class="nav-link <?= $page=='hasil'?'active':'' ?>" href="index.php?page=hasil">Perankingan</a></li>
                    <li class="nav-item"><a class="btn btn-danger btn-sm px-4 rounded-pill ms-2" href="#" onclick="konfirmasiLogout()">Logout</a></li>
                </ul>
            </div>
        </div>
    </nav>

    <div class="container pb-5">

        <?php if ($page == 'dashboard'): ?>
            <div class="row g-4 animate__animated animate__fadeIn">
                <div class="col-12 text-center my-4">
                    <h2 class="fw-bold">Dashboard Admin</h2>
                    <p class="text-muted">Selamat datang di Sistem Pendukung Keputusan Siswa Berprestasi</p>
                </div>
                <?php 
                    $ck = $conn->query("SELECT COUNT(*) as c FROM kriteria")->fetch_assoc()['c'];
                    $cs = $conn->query("SELECT COUNT(*) as c FROM siswa")->fetch_assoc()['c'];
                ?>
                <div class="col-md-6">
                    <div class="card p-4 h-100 bg-white border-start border-5 border-success">
                        <div class="d-flex align-items-center">
                            <div class="bg-success bg-opacity-10 p-3 rounded-circle text-success me-3"><i class="fas fa-list fa-2x"></i></div>
                            <div><h6 class="text-muted mb-0">Total Kriteria</h6><h2 class="fw-bold mb-0"><?= $ck ?></h2></div>
                        </div>
                    </div>
                </div>
                <div class="col-md-6">
                    <div class="card p-4 h-100 bg-white border-start border-5 border-primary">
                        <div class="d-flex align-items-center">
                            <div class="bg-primary bg-opacity-10 p-3 rounded-circle text-primary me-3"><i class="fas fa-users fa-2x"></i></div>
                            <div><h6 class="text-muted mb-0">Total Siswa</h6><h2 class="fw-bold mb-0"><?= $cs ?></h2></div>
                        </div>
                    </div>
                </div>
                <div class="col-12">
                    <div class="card bg-success text-white p-5 text-center" style="background: linear-gradient(135deg, #10b981 0%, #047857 100%);">
                        <h3>Siap Melakukan Seleksi?</h3>
                        <p class="mb-4 text-white-50">Pastikan semua data siswa dan nilai telah terinput dengan benar sebelum melihat hasil.</p>
                        <a href="index.php?page=hasil" class="btn btn-light text-success fw-bold px-5 rounded-pill shadow">Lihat Ranking</a>
                    </div>
                </div>
            </div>

        <?php elseif ($page == 'kriteria'): ?>
            <div class="card">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <h5 class="fw-bold mb-0">Manajemen Kriteria</h5>
                    <button class="btn btn-primary btn-sm rounded-pill px-3" data-bs-toggle="modal" data-bs-target="#modalKriteria"><i class="fas fa-plus me-1"></i> Tambah</button>
                </div>
                <div class="card-body">
                    <div class="table-responsive">
                        <table class="table table-hover align-middle">
                            <thead class="table-light">
                                <tr><th>Kode</th><th>Nama Kriteria</th><th>Atribut</th><th>Bobot</th><th width="100">Aksi</th></tr>
                            </thead>
                            <tbody>
                                <?php $q = $conn->query("SELECT * FROM kriteria ORDER BY kode ASC"); while($r = $q->fetch_assoc()): ?>
                                <tr>
                                    <td class="fw-bold text-success"><?= $r['kode'] ?></td>
                                    <td><?= $r['nama'] ?></td>
                                    <td><span class="badge rounded-pill bg-<?= $r['atribut']=='benefit'?'success':'danger' ?>"><?= strtoupper($r['atribut']) ?></span></td>
                                    <td><?= $r['bobot'] ?></td>
                                    <td>
                                        <button class="btn btn-warning btn-sm text-white" onclick="editKriteria('<?= $r['id'] ?>','<?= $r['kode'] ?>','<?= $r['nama'] ?>','<?= $r['atribut'] ?>','<?= $r['bobot'] ?>')"><i class="fas fa-edit"></i></button>
                                        <button class="btn btn-danger btn-sm" onclick="konfirmasiHapus('index.php?act=hapus&tabel=kriteria&id=<?= $r['id'] ?>')"><i class="fas fa-trash"></i></button>
                                    </td>
                                </tr>
                                <?php endwhile; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

        <?php elseif ($page == 'siswa'): ?>
            <div class="card">
                <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <h5 class="fw-bold mb-0">Data Siswa & Penilaian</h5>
                    <div>
                        <button class="btn btn-success btn-sm rounded-pill px-3" data-bs-toggle="modal" data-bs-target="#modalImport"><i class="fas fa-file-excel me-1"></i> Import</button>
                        <a href="index.php?act=export_csv" class="btn btn-outline-success btn-sm rounded-pill px-3"><i class="fas fa-download me-1"></i> Export</a>
                        <button class="btn btn-primary btn-sm rounded-pill px-3" data-bs-toggle="modal" data-bs-target="#modalSiswa" onclick="resetFormSiswa()"><i class="fas fa-plus me-1"></i> Tambah</button>
                    </div>
                </div>
                <div class="card-body">
                    <form method="POST" id="formMassDelete">
                        <div class="mb-3">
                            <button type="button" class="btn btn-danger btn-sm" onclick="konfirmasiHapusMassal()"><i class="fas fa-trash me-1"></i> Hapus Terpilih</button>
                        </div>
                        <div class="table-responsive">
                            <table class="table table-hover table-bordered align-middle table-custom" id="tabelSiswa">
                                <thead class="table-light">
                                    <tr>
                                        <th class="text-center" width="40"><input type="checkbox" id="checkAll"></th>
                                        <th class="text-center" width="50">No</th>
                                        <th class="text-center">NISN</th>
                                        <th class="text-start">Nama Siswa</th>
                                        <th class="text-center">Kelas</th>
                                        <?php 
                                            $k_arr=[]; 
                                            $qk=$conn->query("SELECT * FROM kriteria ORDER BY kode ASC"); 
                                            while($k=$qk->fetch_assoc()){ 
                                                $k_arr[]=$k; 
                                                // HEADER UPDATE: Kode (atas) + Nama (bawah kecil)
                                                echo "<th class='text-center bg-light' style='min-width:100px;'>
                                                        <span class='fw-bold text-dark'>{$k['kode']}</span><br>
                                                        <span class='text-muted' style='font-size:10px; font-weight:normal;'>{$k['nama']}</span>
                                                      </th>"; 
                                            } 
                                        ?>
                                        <th class="text-center" width="80">Aksi</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php 
                                    $no=1; $qs=$conn->query("SELECT * FROM siswa ORDER BY id DESC"); 
                                    while($s=$qs->fetch_assoc()):
                                        $n_arr=[]; foreach($k_arr as $k){
                                            $vn=$conn->query("SELECT nilai FROM nilai WHERE id_siswa='{$s['id']}' AND id_kriteria='{$k['id']}'")->fetch_assoc();
                                            $n_arr[$k['id']]=$vn?$vn['nilai']:0;
                                        }
                                        $json=htmlspecialchars(json_encode($n_arr));
                                    ?>
                                    <tr>
                                        <td class="text-center"><input type="checkbox" name="pilih_siswa[]" value="<?= $s['id'] ?>" class="checkItem"></td>
                                        <td class="text-center"><?= $no++ ?></td>
                                        <td class="text-center"><?= $s['nisn'] ?></td>
                                        <td class="text-start fw-bold"><?= $s['nama_siswa'] ?></td>
                                        <td class="text-center"><span class="badge bg-secondary"><?= $s['kelas'] ?></span></td>
                                        
                                        <?php foreach($k_arr as $k): ?>
                                            <td class="text-center"><?= $n_arr[$k['id']] ?></td>
                                        <?php endforeach; ?>
                                        
                                        <td class="text-center">
                                            <button type="button" class="btn btn-warning btn-sm text-white" onclick="editSiswa('<?= $s['id'] ?>','<?= $s['nisn'] ?>','<?= $s['nama_siswa'] ?>','<?= $s['kelas'] ?>', <?= $json ?>)"><i class="fas fa-edit"></i></button>
                                        </td>
                                    </tr>
                                    <?php endwhile; ?>
                                </tbody>
                            </table>
                        </div>
                        <input type="hidden" name="hapus_massal_siswa" value="1">
                    </form>
                </div>
            </div>

        <?php elseif ($page == 'hasil'): ?>
            <div class="card">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <h5 class="fw-bold mb-0 text-success"><i class="fas fa-trophy me-2"></i>Hasil Perankingan (SAW)</h5>
                    <button onclick="window.print()" class="btn btn-secondary btn-sm"><i class="fas fa-print me-1"></i> Cetak</button>
                </div>
                <div class="card-body">
                    <?php $hasil = hitungSAW($conn); ?>
                    <div class="table-responsive">
                        <table class="table table-striped align-middle" id="tabelHasil">
                            <thead class="bg-success text-white">
                                <tr>
                                    <th class="text-center">Rank</th>
                                    <th>Nama Siswa</th>
                                    <th class="text-center">Kelas</th>
                                    <th class="text-center">NISN</th>
                                    <th class="text-center">Skor Akhir</th>
                                    <th class="text-center">Status</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if($hasil): $rank=1; foreach($hasil as $h): ?>
                                <tr>
                                    <td class="text-center">
                                        <?php 
                                            if($rank==1) echo "<span class='badge badge-rank-1 rounded-circle p-2 fs-6'>1</span>";
                                            elseif($rank==2) echo "<span class='badge badge-rank-2 rounded-circle p-2 fs-6'>2</span>";
                                            elseif($rank==3) echo "<span class='badge badge-rank-3 rounded-circle p-2 fs-6'>3</span>";
                                            else echo "<span class='fw-bold text-muted'>$rank</span>";
                                        ?>
                                    </td>
                                    <td class="fw-bold"><?= $h['nama_siswa'] ?></td>
                                    <td class="text-center"><?= $h['kelas'] ?></td>
                                    <td class="text-center text-muted small"><?= $h['nisn'] ?></td>
                                    <td class="text-center fw-bold text-primary"><?= $h['nilai_akhir'] ?></td>
                                    <td class="text-center"><?= ($rank<=3) ? '<span class="badge bg-success">Rekomendasi</span>' : '<span class="badge bg-light text-secondary border">Waiting List</span>' ?></td>
                                </tr>
                                <?php $rank++; endforeach; endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        <?php endif; ?>

    </div>

    <div class="modal fade" id="modalKriteria" tabindex="-1"><div class="modal-dialog"><div class="modal-content">
        <form method="POST"><div class="modal-header"><h5 class="modal-title fw-bold">Form Kriteria</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
        <div class="modal-body">
            <input type="hidden" name="id" id="id_kriteria">
            <div class="mb-3"><label>Kode</label><input type="text" name="kode" id="kode" class="form-control" required></div>
            <div class="mb-3"><label>Nama</label><input type="text" name="nama" id="nama" class="form-control" required></div>
            <div class="mb-3"><label>Atribut</label><select name="atribut" id="atribut" class="form-select"><option value="benefit">Benefit</option><option value="cost">Cost</option></select></div>
            <div class="mb-3"><label>Bobot</label><input type="number" step="0.01" name="bobot" id="bobot" class="form-control" required></div>
        </div>
        <div class="modal-footer"><button type="submit" name="simpan_kriteria" class="btn btn-primary w-100">Simpan</button></div></form>
    </div></div></div>

    <div class="modal fade" id="modalSiswa" tabindex="-1"><div class="modal-dialog modal-lg"><div class="modal-content">
        <form method="POST"><div class="modal-header"><h5 class="modal-title fw-bold">Form Siswa</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
        <div class="modal-body">
            <input type="hidden" name="id" id="id_siswa">
            <div class="row">
                <div class="col-md-4 mb-3"><label>NISN</label><input type="text" name="nisn" id="input_nisn" class="form-control" required></div>
                <div class="col-md-5 mb-3"><label>Nama</label><input type="text" name="nama" id="input_nama" class="form-control" required></div>
                <div class="col-md-3 mb-3"><label>Kelas</label><select name="kelas" id="input_kelas" class="form-select"><option value="1">1</option><option value="2">2</option><option value="3">3</option><option value="4">4</option><option value="5">5</option><option value="6">6</option></select></div>
                <div class="col-12"><hr><h6>Nilai Kriteria</h6></div>
                <?php foreach($k_arr as $k): ?>
                <div class="col-md-6 mb-3"><label class="small text-muted"><?= $k['nama'] ?> (<?= $k['kode'] ?>)</label><input type="number" step="0.01" name="nilai_<?= $k['id'] ?>" id="input_nilai_<?= $k['id'] ?>" class="form-control" placeholder="0" required></div>
                <?php endforeach; ?>
            </div>
        </div>
        <div class="modal-footer"><button type="submit" name="simpan_siswa" class="btn btn-primary w-100">Simpan</button></div></form>
    </div></div></div>

    <div class="modal fade" id="modalImport" tabindex="-1"><div class="modal-dialog"><div class="modal-content">
        <form method="POST" enctype="multipart/form-data"><div class="modal-header"><h5 class="modal-title fw-bold">Import CSV</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
        <div class="modal-body">
            <div class="alert alert-info small">Gunakan fitur <b>Export</b> terlebih dahulu untuk mendapatkan template yang benar.</div>
            <input type="file" name="file_csv" class="form-control" accept=".csv" required>
        </div>
        <div class="modal-footer"><button type="submit" name="import_csv" class="btn btn-success w-100">Upload</button></div></form>
    </div></div></div>

    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://cdn.datatables.net/1.13.4/js/jquery.dataTables.min.js"></script>
    <script src="https://cdn.datatables.net/1.13.4/js/dataTables.bootstrap5.min.js"></script>
    
    <script>
        $(document).ready(function() {
            // Setup DataTable Siswa
            $('#tabelSiswa').DataTable({ 
                "order": [], 
                "columnDefs": [
                    { "orderable": false, "targets": [0, -1] }, // No sort on Checkbox & Action
                    { "className": "text-center", "targets": [1, 2, 4] }, // Center No, NISN, Kelas
                    { "className": "text-start", "targets": [3] } // Left align Nama
                ]
            });
            
            // Setup DataTable Hasil
            $('#tabelHasil').DataTable({
                "columnDefs": [
                    { "className": "text-center", "targets": [0, 2, 3, 4, 5] },
                    { "className": "text-start", "targets": [1] }
                ]
            });

            $('#checkAll').click(function() { $('.checkItem').prop('checked', this.checked); });
        });

        // SweetAlert Logic
        function konfirmasiHapus(url) {
            Swal.fire({
                title: 'Yakin hapus data?', text: "Data tidak bisa dikembalikan!", icon: 'warning',
                showCancelButton: true, confirmButtonColor: '#d33', confirmButtonText: 'Ya, Hapus!'
            }).then((result) => { if (result.isConfirmed) window.location.href = url; });
        }

        function konfirmasiHapusMassal() {
            if ($('.checkItem:checked').length === 0) {
                Swal.fire('Pilih Data', 'Centang setidaknya satu data untuk dihapus.', 'info');
                return;
            }
            Swal.fire({
                title: 'Hapus data terpilih?', text: "Semua data yang dicentang akan dihapus permanen.", icon: 'warning',
                showCancelButton: true, confirmButtonColor: '#d33', confirmButtonText: 'Ya, Hapus Massal!'
            }).then((result) => { if (result.isConfirmed) document.getElementById('formMassDelete').submit(); });
        }

        function konfirmasiLogout() {
            Swal.fire({
                title: 'Konfirmasi Logout', icon: 'question', showCancelButton: true, confirmButtonText: 'Ya, Keluar'
            }).then((result) => { if (result.isConfirmed) window.location.href = 'index.php?act=logout'; });
        }

        // Helper Edit
        function editKriteria(id,k,n,a,b) {
            $('#id_kriteria').val(id); $('#kode').val(k); $('#nama').val(n); $('#atribut').val(a); $('#bobot').val(b);
            new bootstrap.Modal('#modalKriteria').show();
        }
        function editSiswa(id,n,nm,k,vals) {
            $('#id_siswa').val(id); $('#input_nisn').val(n); $('#input_nama').val(nm); $('#input_kelas').val(k);
            $.each(vals, function(key, val) { $('#input_nilai_'+key).val(val); });
            new bootstrap.Modal('#modalSiswa').show();
        }
        function resetFormSiswa() {
            $('#id_siswa').val(''); $('#input_nisn').val(''); $('#input_nama').val(''); 
            $('input[type=number]').val('');
        }
    </script>
<?php endif; ?>
</body>
</html>
