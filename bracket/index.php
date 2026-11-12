<?php
require "../includes/auth.php";
require "../config/database.php";

$title = "Bracket Tournament";
include "../includes/header.php";
include "../includes/navbar.php";

$categories = [
    [
        "title" => "Sumo 1 Kg",
        "group" => "sumo1kg_group.php",
        "knockout" => "sumo1kg_knockout.php"
    ],
    [
        "title" => "Sumo Basic",
        "group" => "sumobasic_group.php",
        "knockout" => null
    ],
    [
        "title" => "Robot Soccer Junior",
        "group" => null,
        "knockout" => "soccerjunior.php"
    ],
    [
        "title" => "Robot Soccer Senior",
        "group" => null,
        "knockout" => "soccersenior.php"
    ]
];
?>
<style>
:root {
    --bg: #071914;
    --card: #0d2820;
    --border: #1a4d3e;
    --neon-green: #00ff88;
    --neon-cyan: #00e5ff;
    --text: #e2f8ec;
    --muted: #94c4b4;
}

/* Override body background & prevent horizontal scroll */
body {
    background-color: var(--bg);
    color: var(--text);
    overflow-x: hidden;
}

/* Card Styling */
.card-greentech {
    background: var(--card);
    border: 1px solid var(--border);
    border-radius: 16px;
    transition: all .3s cubic-bezier(0.4, 0, 0.2, 1);
    height: 100%;
}

.card-greentech:hover {
    transform: translateY(-4px);
    border-color: var(--neon-green);
    box-shadow: 0 10px 25px rgba(0, 255, 136, 0.12);
}

.card-greentech .card-header {
    background: rgba(0, 0, 0, 0.25);
    border-bottom: 1px solid var(--border);
    padding: 16px 20px;
    border-top-left-radius: 15px;
    border-top-right-radius: 15px;
}

.card-greentech .card-title {
    color: var(--neon-green);
    font-weight: 700;
    letter-spacing: 0.5px;
    margin: 0;
    font-size: 16px;
}

/* Custom Buttons Responsif */
.btn-greentech-primary {
    background: linear-gradient(135deg, #00b894, #00cec9);
    border: none;
    color: #04140f;
    font-weight: 700;
    transition: 0.3s;
    font-size: 13px;
}

.btn-greentech-primary:hover {
    color: #fff;
    box-shadow: 0 0 15px rgba(0, 206, 201, 0.4);
}

.btn-outline-greentech-primary {
    background: transparent;
    border: 1px solid #00cec9;
    color: #00cec9;
    font-weight: 600;
    transition: 0.3s;
    font-size: 13px;
}

.btn-outline-greentech-primary:hover {
    background: rgba(0, 206, 201, 0.15);
    color: #fff;
    border-color: var(--neon-cyan);
}

.btn-greentech-accent {
    background: var(--neon-green);
    border: none;
    color: #04140f;
    font-weight: 700;
    transition: 0.3s;
    font-size: 13px;
}

.btn-greentech-accent:hover {
    color: #04140f;
    box-shadow: 0 0 15px rgba(0, 255, 136, 0.5);
}

.btn-outline-greentech-accent {
    background: transparent;
    border: 1px solid var(--neon-green);
    color: var(--neon-green);
    font-weight: 600;
    transition: 0.3s;
    font-size: 13px;
}

.btn-outline-greentech-accent:hover {
    background: rgba(0, 255, 136, 0.15);
    color: var(--neon-green);
}

.text-muted-greentech {
    color: var(--muted) !important;
}

/* Penyesuaian tombol pada layar sangat kecil */
@media (max-width: 400px) {
    .btn-greentech-primary, 
    .btn-outline-greentech-primary, 
    .btn-greentech-accent, 
    .btn-outline-greentech-accent {
        font-size: 11px;
        padding-left: 4px;
        padding-right: 4px;
    }
}
</style>

<div class="container-fluid px-3 px-md-4 py-4">
    <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center mb-4 gap-2">
        <div>
            <h2 class="fw-bold text-white mb-1 fs-4 fs-md-3">
                🏆 Dashboard <span style="color: var(--neon-green);">Bracket</span>
            </h2>
            <p class="text-muted-greentech mb-0 fs-6">Pilih sistem pertandingan untuk setiap kategori kompetisi.</p>
        </div>
    </div>

    <div class="row g-3 g-md-4">
    <?php foreach($categories as $item): ?>
        <div class="col-12 col-lg-6">
            <div class="card card-greentech shadow">
                <div class="card-header">
                    <h5 class="card-title">🤖 <?=htmlspecialchars($item['title'])?></h5>
                </div>
                <div class="card-body p-3 p-md-4">
                    <div class="d-grid gap-3">
                        <?php if($item['group']): ?>
                            <div class="row g-2">
                                <div class="col-6">
                                    <a href="<?=$item['group']?>" class="btn btn-greentech-primary w-100 py-2.5">
                                        📊 Sistem Group
                                    </a>
                                </div>
                                <div class="col-6">
                                    <a href="generate_group.php?kategori=<?=urlencode($item['title'])?>" class="btn btn-outline-greentech-primary w-100 py-2.5">
                                        ⚡ Generate Group
                                    </a>
                                </div>
                            </div>
                        <?php endif; ?>

                        <?php if($item['knockout']): ?>
                            <div class="row g-2">
                                <div class="col-6">
                                    <a href="<?=$item['knockout']?>" class="btn btn-greentech-accent w-100 py-2.5">
                                        🥊 Sistem Knockout
                                    </a>
                                </div>
                                <div class="col-6">
                                    <a href="generate_knockout.php?kategori=<?=urlencode($item['title'])?>" class="btn btn-outline-greentech-accent w-100 py-2.5">
                                        ⚡ Generate Knockout
                                    </a>
                                </div>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    <?php endforeach; ?>
    </div>
</div>

<?php include "../includes/footer.php"; ?>