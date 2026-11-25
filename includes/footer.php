<footer class="src-footer">
    <div class="container">
        <div class="src-footer-brand">
            <span class="src-footer-title">Management System Perlombaan</span>
        </div>

        <div class="src-footer-line"></div>

        <div class="src-footer-copy">
            © 2026 Sukabumi Robotic Competition · All Rights Reserved
        </div>
    </div>
</footer>

<style>
.src-footer {
    position: relative;
    margin-top: 50px;
    padding: 26px 15px 22px;
    text-align: center;
    color: #aab7c8;
    background: linear-gradient(
        135deg,
        #061a33,
        #0b3159
    );
    border-top: 1px solid rgba(217,164,65,.35);
    box-shadow: 0 -8px 30px rgba(6,26,51,.12);
    overflow: hidden;
}

.src-footer::before {
    content: "";
    position: absolute;
    left: 50%;
    top: -80px;
    transform: translateX(-50%);
    width: 280px;
    height: 140px;
    background: rgba(217,164,65,.08);
    border-radius: 50%;
    filter: blur(25px);
}

.src-footer-brand,
.src-footer-copy,
.src-footer-line {
    position: relative;
    z-index: 2;
}

.src-footer-brand {
    display: flex;
    justify-content: center;
    align-items: center;
    gap: 10px;
    flex-wrap: wrap;
}

.src-footer-title {
    color: #f3d58a;
    font-size: 18px;
    font-weight: 800;
    letter-spacing: .5px;
}

.src-footer-line {
    width: 80px;
    height: 2px;
    margin: 15px auto 12px;
    background: linear-gradient(
        90deg,
        #1677c8,
        #d9a441,
        #16a36a
    );
    border-radius: 10px;
}

.src-footer-copy {
    color: rgba(255,255,255,.45);
    font-size: 10px;
}

@media (max-width: 576px) {
    .src-footer {
        padding: 22px 12px 18px;
    }

    .src-footer-title {
        font-size: 15px;
    }
}
</style>