<footer class="src-footer">
    <div class="container">
        <div class="src-footer-brand">
            <span class="src-footer-title">SRC <strong>2026</strong></span>
            <span class="src-footer-divider">•</span>
            <span class="src-footer-system">Tournament Management System</span>
        </div>

        <div class="src-footer-subtitle">
            <i class="bi bi-cpu"></i>
            GreenTech & AI
            <span>•</span>
            Autonomous Robots for Sustainable Future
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
.src-footer-subtitle,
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
    color: #fff;
    font-size: 18px;
    font-weight: 800;
    letter-spacing: .5px;
}

.src-footer-title strong {
    color: #f3d58a;
}

.src-footer-divider {
    color: #d9a441;
    font-weight: 800;
}

.src-footer-system {
    color: rgba(255,255,255,.75);
    font-size: 13px;
    font-weight: 600;
}

.src-footer-subtitle {
    margin-top: 8px;
    color: #8fd8b5;
    font-size: 11px;
    letter-spacing: .3px;
}

.src-footer-subtitle i {
    color: #f3d58a;
    margin-right: 5px;
}

.src-footer-subtitle span {
    color: #d9a441;
    margin: 0 7px;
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
        font-size: 16px;
    }

    .src-footer-system {
        font-size: 12px;
    }

    .src-footer-subtitle {
        line-height: 1.7;
    }
}
</style>