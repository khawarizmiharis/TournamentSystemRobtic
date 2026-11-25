<?php
require "../includes/auth.php";
require "../config/database.php";

$participantTables = [
    "fast_building_sd",
    "fast_building_tk",
    "line_follower",
    "innovative_challenge",
    "creative_innovation_sd",
    "creative_innovation_smp",
    "creative_innovation_sma",
    "coding_scratch_sd",
    "sumo_1kg",
    "sumo_basic",
    "robot_soccer_junior",
    "robot_soccer_open_senior"
];

$sessionCategories = [
    "fastbuilding-sd",
    "fastbuilding-tk",
    "line-follower",
    "innovative-challenge",
    "creative-innovation-sd",
    "creative-innovation-smp",
    "creative-innovation-sma",
    "coding-scratch-sd",
    "sumo-1kg",
    "sumo-basic",
    "robot-soccer-junior",
    "robot-soccer-open-senior"
];
$sessionCategoryTables = array_combine($sessionCategories, $participantTables);

$bracketPages = [
    "sumo1kg_group",
    "sumo1kg_knockout",
    "sumobasic_group",
    "soccerjunior",
    "soccersenior"
];

$table = $_POST["table"] ?? $_GET["table"] ?? "";
$id = (int) ($_POST["id"] ?? $_GET["id"] ?? 0);
$returnTo = $_POST["return_to"] ?? $_GET["return_to"] ?? "";
$sessionCategory = $_POST["session_category"] ?? $_GET["session_category"] ?? "";

if (!in_array($table, $participantTables, true) || $id <= 0) {
    http_response_code(400);
    exit("Peserta tidak valid.");
}

if ($returnTo === "sesi") {
    if (!isset($sessionCategoryTables[$sessionCategory]) || $sessionCategoryTables[$sessionCategory] !== $table) {
        http_response_code(400);
        exit("Kategori sesi tidak valid.");
    }
    $returnUrl = "../sesi/index.php?kategori=" . urlencode($sessionCategory);
} elseif (in_array($returnTo, $bracketPages, true)) {
    $returnUrl = "../bracket/" . $returnTo . ".php";
} else {
    http_response_code(400);
    exit("Halaman kembali tidak valid.");
}

$error = "";

$stmt = $conn->prepare("SELECT nama_peserta, sekolah FROM `{$table}` WHERE id = ? LIMIT 1");
$stmt->bind_param("i", $id);
$stmt->execute();
$participant = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$participant) {
    http_response_code(404);
    exit("Peserta tidak ditemukan.");
}

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $name = trim($_POST["nama_peserta"] ?? "");
    $school = trim($_POST["sekolah"] ?? "");

    if ($name === "" || strlen($name) > 255 || strlen($school) > 255) {
        $error = "Nama wajib diisi dan nama/sekolah tidak boleh lebih dari 255 karakter.";
    } else {
        $stmt = $conn->prepare("UPDATE `{$table}` SET nama_peserta = ?, sekolah = ? WHERE id = ?");
        $stmt->bind_param("ssi", $name, $school, $id);
        $stmt->execute();
        $stmt->close();

        $separator = strpos($returnUrl, "?") === false ? "?" : "&";
        header("Location: " . $returnUrl . $separator . "status=participant_updated");
        exit;
    }

    $participant["nama_peserta"] = $name;
    $participant["sekolah"] = $school;
}

$title = "Edit Peserta";
include "../includes/header.php";
include "../includes/navbar.php";
?>

<main class="container py-4">
    <div class="card shadow-sm mx-auto" style="max-width: 640px;">
        <div class="card-header">
            <h1 class="h5 mb-0">Edit Peserta</h1>
        </div>
        <div class="card-body">
            <?php if ($error !== ""): ?>
                <div class="alert alert-danger"><?= htmlspecialchars($error, ENT_QUOTES, "UTF-8") ?></div>
            <?php endif; ?>
            <form method="post">
                <input type="hidden" name="table" value="<?= htmlspecialchars($table, ENT_QUOTES, "UTF-8") ?>">
                <input type="hidden" name="id" value="<?= $id ?>">
                <input type="hidden" name="return_to" value="<?= htmlspecialchars($returnTo, ENT_QUOTES, "UTF-8") ?>">
                <input type="hidden" name="session_category" value="<?= htmlspecialchars($sessionCategory, ENT_QUOTES, "UTF-8") ?>">
                <div class="mb-3">
                    <label class="form-label" for="nama_peserta">Nama peserta/tim</label>
                    <input class="form-control" id="nama_peserta" name="nama_peserta" maxlength="255" required
                           value="<?= htmlspecialchars($_POST["nama_peserta"] ?? $participant["nama_peserta"], ENT_QUOTES, "UTF-8") ?>">
                </div>
                <div class="mb-3">
                    <label class="form-label" for="sekolah">Sekolah</label>
                    <input class="form-control" id="sekolah" name="sekolah" maxlength="255"
                           value="<?= htmlspecialchars($_POST["sekolah"] ?? $participant["sekolah"], ENT_QUOTES, "UTF-8") ?>">
                </div>
                <div class="d-flex gap-2">
                    <button class="btn btn-primary" type="submit"><i class="fas fa-save me-1"></i>Simpan</button>
                    <a class="btn btn-outline-secondary" href="<?= htmlspecialchars($returnUrl, ENT_QUOTES, "UTF-8") ?>">Batal</a>
                </div>
            </form>
        </div>
    </div>
</main>

<?php include "../includes/footer.php"; ?>
