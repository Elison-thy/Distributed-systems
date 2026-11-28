HGFMNNHJHJHGHJNHBHBBH
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<?php $year = date('Y'); ?>
<title>EventHub — Discover and Create Great Events</title>
<meta name="description" content="EventHub is a modern event management system for organizers and participants — create events, sell tickets, track earnings, and connect with your audience.">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800;900&display=swap" rel="stylesheet">
<style>
    :root {
        --primary: #6366f1;
        --primary-dark: #4f46e5;
        --accent: #ec4899;
        --purple: #8b5cf6;
        --cyan: #06b6d4;
        --success: #10b981;
        --warning: #f59e0b;
        --text: #0f172a;
        --muted: #64748b;
        --border: #e2e8f0;
        --bg: #ffffff;
        --bg-soft: #f8fafc;
    }

    * { box-sizing: border-box; margin: 0; padding: 0; }

    html { scroll-behavior: smooth; }

    body {
        font-family: 'Inter', -apple-system, BlinkMacSystemFont, sans-serif;
        background: var(--bg);
        color: var(--text);
        line-height: 1.6;
        overflow-x: hidden;
    }

    /* ============ NAVIGATION ============ */
    nav {
        position: fixed;
        top: 0; left: 0; right: 0;
        z-index: 100;
        padding: 18px 40px;
        display: flex;
        justify-content: space-between;
        align-items: center;
        background: rgba(255, 255, 255, 0.85);
        backdrop-filter: blur(20px);
        border-bottom: 1px solid rgba(226, 232, 240, 0.6);
        transition: all 0.3s ease;
    }
    nav.scrolled {
        padding: 12px 40px;
        box-shadow: 0 4px 20px -8px rgba(0, 0, 0, 0.08);
    }

    .logo {
        display: flex;
        align-items: center;
        gap: 12px;
        font-weight: 900;
        font-size: 20px;
        letter-spacing: -0.5px;
        text-decoration: none;
        color: var(--text);
    }
    .logo-icon {
        width: 38px; height: 38px;
        border-radius: 11px;
        background: linear-gradient(135deg, var(--primary), var(--accent));
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 20px;
        box-shadow: 0 8px 20px -6px rgba(99, 102, 241, 0.6);
    }

    .nav-links {
        display: flex;
        gap: 32px;
        align-items: center;
        font-size: 14px;
        font-weight: 600;
    }
    .nav-links a {
        color: var(--muted);
        text-decoration: none;
        transition: color 0.2s;
        position: relative;
    }
    .nav-links a:hover { color: var(--primary); }
    .nav-links a::after {
        content: '';
        position: absolute;
        left: 0; bottom: -4px;
        width: 0; height: 2px;
        background: linear-gradient(90deg, var(--primary), var(--accent));
        transition: width 0.3s;
    }
    .nav-links a:hover::after { width: 100%; }

    .nav-cta {
        padding: 10px 22px;
        background: linear-gradient(135deg, var(--primary), var(--purple));
        color: #fff !important;
        border-radius: 10px;
        font-weight: 700;
        box-shadow: 0 8px 20px -8px rgba(99, 102, 241, 0.7);
        transition: all 0.25s;
    }
    .nav-cta:hover {
        transform: translateY(-2px);
        box-shadow: 0 12px 26px -8px rgba(99, 102, 241, 0.9);
    }
    .nav-cta::after { display: none; }

    /* ============ HERO ============ */
    .hero {
        min-height: 100vh;
        display: flex;
        flex-direction: column;
        justify-content: center;
        align-items: center;
        padding: 140px 40px 80px;
        text-align: center;
        position: relative;
        overflow: hidden;
    }

    .hero::before {
        content: '';
        position: absolute;
        top: -20%;
        left: 50%;
        transform: translateX(-50%);
        width: 1200px;
        height: 1200px;
        background:
            radial-gradient(circle, rgba(99, 102, 241, 0.12) 0%, transparent 60%),
            radial-gradient(circle at 30% 40%, rgba(236, 72, 153, 0.1) 0%, transparent 60%);
        filter: blur(60px);
        z-index: -1;
        animation: pulse 8s ease-in-out infinite;
    }
    @keyframes pulse {
        0%,100% { transform: translateX(-50%) scale(1); opacity: 0.8; }
        50%     { transform: translateX(-50%) scale(1.1); opacity: 1; }
    }

    .hero-badge {
        display: inline-flex;
        align-items: center;
        gap: 8px;
        padding: 8px 18px;
        background: linear-gradient(135deg, #eef2ff, #fce7f3);
        color: var(--primary);
        border-radius: 30px;
        font-size: 13px;
        font-weight: 800;
        margin-bottom: 26px;
        letter-spacing: 0.3px;
        animation: fadeDown 0.7s ease;
    }
    .hero-badge .dot {
        width: 8px; height: 8px;
        background: var(--success);
        border-radius: 50%;
        animation: blink 2s ease-in-out infinite;
    }
    @keyframes blink {
        0%,100% { opacity: 1; }
        50%     { opacity: 0.4; }
    }

    .hero h1 {
        font-size: 72px;
        font-weight: 900;
        letter-spacing: -3px;
        line-height: 1.05;
        max-width: 1000px;
        margin-bottom: 26px;
        animation: fadeUp 0.9s ease 0.1s backwards;
    }
    .hero h1 .gradient {
        background: linear-gradient(135deg, var(--primary) 0%, var(--purple) 50%, var(--accent) 100%);
        -webkit-background-clip: text;
        background-clip: text;
        color: transparent;
    }

    .hero p.lead {
        font-size: 19px;
        color: var(--muted);
        max-width: 680px;
        line-height: 1.65;
        margin-bottom: 42px;
        animation: fadeUp 0.9s ease 0.25s backwards;
    }

    .hero-actions {
        display: flex;
        gap: 14px;
        flex-wrap: wrap;
        justify-content: center;
        animation: fadeUp 0.9s ease 0.4s backwards;
    }
    .btn {
        display: inline-flex;
        align-items: center;
        gap: 10px;
        padding: 15px 30px;
        border-radius: 12px;
        font-size: 15px;
        font-weight: 700;
        font-family: inherit;
        text-decoration: none;
        border: none;
        cursor: pointer;
        transition: all 0.3s;
    }
    .btn-primary {
        background: linear-gradient(135deg, var(--primary), var(--purple));
        color: #fff;
        box-shadow: 0 12px 26px -8px rgba(99, 102, 241, 0.7);
    }
    .btn-primary:hover {
        transform: translateY(-3px);
        box-shadow: 0 18px 36px -8px rgba(99, 102, 241, 0.9);
    }
    .btn-accent {
        background: linear-gradient(135deg, var(--accent), var(--purple));
        color: #fff;
        box-shadow: 0 12px 26px -8px rgba(236, 72, 153, 0.7);
    }
    .btn-accent:hover {
        transform: translateY(-3px);
        box-shadow: 0 18px 36px -8px rgba(236, 72, 153, 0.9);
    }
    .btn-ghost {
        background: #fff;
        color: var(--text);
        border: 1.5px solid var(--border);
    }
    .btn-ghost:hover {
        border-color: var(--primary);
        color: var(--primary);
        transform: translateY(-3px);
    }
    .btn svg { width: 17px; height: 17px; }

    @keyframes fadeUp {
        from { opacity: 0; transform: translateY(30px); }
        to   { opacity: 1; transform: translateY(0); }
    }
    @keyframes fadeDown {
        from { opacity: 0; transform: translateY(-20px); }
        to   { opacity: 1; transform: translateY(0); }
    }

    /* ============ STATS STRIP ============ */
    .stats-strip {
        display: grid;
        grid-template-columns: repeat(4, 1fr);
        gap: 20px;
        max-width: 1000px;
        margin: 70px auto 0;
        width: 100%;
        padding: 0 40px;
        animation: fadeUp 0.9s ease 0.55s backwards;
    }
    .stat-box {
        background: #fff;
        border: 1.5px solid var(--border);
        border-radius: 16px;
        padding: 22px;
        text-align: center;
        transition: all 0.3s;
    }
    .stat-box:hover {
        transform: translateY(-4px);
        border-color: var(--primary);
        box-shadow: 0 15px 30px -15px rgba(99, 102, 241, 0.4);
    }
    .stat-box .num {
        font-size: 30px;
        font-weight: 900;
        background: linear-gradient(135deg, var(--primary), var(--accent));
        -webkit-background-clip: text;
        background-clip: text;
        color: transparent;
        letter-spacing: -1px;
    }
    .stat-box .label {
        font-size: 12px;
        color: var(--muted);
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 1px;
        margin-top: 4px;
    }

    /* ============ SECTIONS ============ */
    section {
        padding: 100px 40px;
    }
    .container {
        max-width: 1200px;
        margin: 0 auto;
    }

    .section-head {
        text-align: center;
        margin-bottom: 60px;
    }
    .section-head .kicker {
        font-size: 12.5px;
        font-weight: 800;
        text-transform: uppercase;
        letter-spacing: 2px;
        background: linear-gradient(135deg, var(--primary), var(--accent));
        -webkit-background-clip: text;
        background-clip: text;
        color: transparent;
        margin-bottom: 12px;
        display: block;
    }
    .section-head h2 {
        font-size: 44px;
        font-weight: 900;
        letter-spacing: -1.5px;
        line-height: 1.15;
        margin-bottom: 14px;
    }
    .section-head p {
        font-size: 17px;
        color: var(--muted);
        max-width: 620px;
        margin: 0 auto;
        line-height: 1.6;
    }

    /* ============ ROLES ============ */
    .roles-section { background: var(--bg-soft); }

    .roles-grid {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 28px;
        max-width: 1000px;
        margin: 0 auto;
    }

    .role-card {
        background: #fff;
        border-radius: 24px;
        padding: 42px 36px;
        text-decoration: none;
        color: var(--text);
        transition: all 0.35s ease;
        border: 2px solid transparent;
        position: relative;
        overflow: hidden;
        box-shadow: 0 4px 12px -6px rgba(0, 0, 0, 0.06);
    }
    .role-card::before {
        content: '';
        position: absolute;
        top: 0; left: 0; right: 0;
        height: 6px;
        transition: height 0.35s;
    }
    .role-card.organizer::before {
        background: linear-gradient(90deg, var(--primary), var(--purple));
    }
    .role-card.participant::before {
        background: linear-gradient(90deg, var(--accent), var(--purple));
    }
    .role-card:hover {
        transform: translateY(-8px);
        box-shadow: 0 30px 60px -20px rgba(0, 0, 0, 0.15);
    }
    .role-card.organizer:hover { border-color: var(--primary); }
    .role-card.participant:hover { border-color: var(--accent); }

    .role-icon {
        width: 72px; height: 72px;
        border-radius: 20px;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 34px;
        margin-bottom: 24px;
    }
    .organizer .role-icon {
        background: linear-gradient(135deg, #eef2ff, #e0e7ff);
    }
    .participant .role-icon {
        background: linear-gradient(135deg, #fce7f3, #ede9fe);
    }

    .role-card h3 {
        font-size: 24px;
        font-weight: 900;
        letter-spacing: -0.6px;
        margin-bottom: 10px;
    }
    .role-card p.role-desc {
        font-size: 14.5px;
        color: var(--muted);
        line-height: 1.65;
        margin-bottom: 24px;
    }
    .role-features {
        list-style: none;
        margin-bottom: 28px;
    }
    .role-features li {
        font-size: 14px;
        color: var(--text);
        margin-bottom: 10px;
        display: flex;
        align-items: flex-start;
        gap: 10px;
        line-height: 1.5;
    }
    .role-features li .check {
        width: 20px; height: 20px;
        border-radius: 50%;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        flex-shrink: 0;
        margin-top: 1px;
        font-size: 11px;
        color: #fff;
        font-weight: 800;
    }
    .organizer .check { background: var(--primary); }
    .participant .check { background: var(--accent); }

    .role-cta {
        display: inline-flex;
        align-items: center;
        gap: 8px;
        padding: 12px 22px;
        border-radius: 10px;
        font-size: 14px;
        font-weight: 800;
        color: #fff;
        transition: 0.2s;
    }
    .organizer .role-cta { background: linear-gradient(135deg, var(--primary), var(--purple)); }
    .participant .role-cta { background: linear-gradient(135deg, var(--accent), var(--purple)); }
    .role-cta svg { width: 16px; height: 16px; transition: transform 0.2s; }
    .role-card:hover .role-cta svg { transform: translateX(4px); }

    /* ============ FEATURES ============ */
    .features-grid {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));
        gap: 22px;
    }
    .feature {
        background: #fff;
        border: 1.5px solid var(--border);
        border-radius: 18px;
        padding: 30px 26px;
        transition: all 0.3s;
        position: relative;
    }
    .feature:hover {
        transform: translateY(-5px);
        border-color: var(--primary);
        box-shadow: 0 20px 40px -20px rgba(99, 102, 241, 0.4);
    }
    .feature-icon {
        width: 52px; height: 52px;
        border-radius: 14px;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 24px;
        margin-bottom: 18px;
    }
    .feature:nth-child(1) .feature-icon { background: #eef2ff; }
    .feature:nth-child(2) .feature-icon { background: #fce7f3; }
    .feature:nth-child(3) .feature-icon { background: #ecfdf5; }
    .feature:nth-child(4) .feature-icon { background: #fffbeb; }
    .feature:nth-child(5) .feature-icon { background: #f0f9ff; }
    .feature:nth-child(6) .feature-icon { background: #faf5ff; }

    .feature h4 {
        font-size: 16px;
        font-weight: 800;
        margin-bottom: 8px;
        letter-spacing: -0.3px;
    }
    .feature p {
        font-size: 13.5px;
        color: var(--muted);
        line-height: 1.6;
    }

    /* ============ HOW IT WORKS ============ */
    .how-section { background: var(--bg-soft); }

    .steps {
        display: grid;
        grid-template-columns: repeat(4, 1fr);
        gap: 22px;
        position: relative;
    }
    .step {
        text-align: center;
        padding: 30px 20px;
        background: #fff;
        border-radius: 18px;
        position: relative;
        transition: 0.3s;
        border: 1.5px solid var(--border);
    }
    .step:hover {
        transform: translateY(-5px);
        border-color: var(--primary);
    }
    .step-num {
        width: 48px; height: 48px;
        margin: 0 auto 18px;
        border-radius: 50%;
        background: linear-gradient(135deg, var(--primary), var(--purple));
        color: #fff;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 18px;
        font-weight: 900;
        box-shadow: 0 10px 24px -8px rgba(99, 102, 241, 0.6);
    }
    .step h4 {
        font-size: 15px;
        font-weight: 800;
        margin-bottom: 8px;
    }
    .step p {
        font-size: 13px;
        color: var(--muted);
        line-height: 1.55;
    }

    /* ============ TECH STACK ============ */
    .tech-grid {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(160px, 1fr));
        gap: 16px;
        max-width: 900px;
        margin: 0 auto;
    }
    .tech-item {
        text-align: center;
        padding: 22px 16px;
        background: #fff;
        border: 1.5px solid var(--border);
        border-radius: 14px;
        transition: 0.3s;
    }
    .tech-item:hover {
        border-color: var(--primary);
        transform: translateY(-4px);
    }
    .tech-emoji {
        font-size: 32px;
        margin-bottom: 10px;
    }
    .tech-item strong {
        display: block;
        font-size: 14px;
        font-weight: 800;
        margin-bottom: 3px;
    }
    .tech-item span {
        font-size: 12px;
        color: var(--muted);
        font-weight: 600;
    }

    /* ============ CTA BANNER ============ */
    .cta-banner {
        background: linear-gradient(135deg, var(--primary) 0%, var(--purple) 50%, var(--accent) 100%);
        border-radius: 28px;
        padding: 70px 50px;
        text-align: center;
        color: #fff;
        position: relative;
        overflow: hidden;
        max-width: 1100px;
        margin: 0 auto;
    }
    .cta-banner::before {
        content: '';
        position: absolute;
        inset: 0;
        background:
            radial-gradient(circle at 20% 30%, rgba(255,255,255,0.15) 0%, transparent 40%),
            radial-gradient(circle at 80% 70%, rgba(255,255,255,0.1) 0%, transparent 50%);
        pointer-events: none;
    }
    .cta-banner h2 {
        font-size: 40px;
        font-weight: 900;
        letter-spacing: -1.2px;
        margin-bottom: 14px;
        position: relative;
        z-index: 1;
    }
    .cta-banner p {
        font-size: 17px;
        opacity: 0.95;
        max-width: 560px;
        margin: 0 auto 32px;
        line-height: 1.6;
        position: relative;
        z-index: 1;
    }
    .cta-actions {
        display: flex;
        gap: 12px;
        justify-content: center;
        flex-wrap: wrap;
        position: relative;
        z-index: 1;
    }
    .cta-actions .btn {
        background: rgba(255, 255, 255, 0.15);
        backdrop-filter: blur(10px);
        color: #fff;
        border: 1.5px solid rgba(255, 255, 255, 0.3);
    }
    .cta-actions .btn:hover {
        background: #fff;
        color: var(--primary);
        transform: translateY(-3px);
    }

    /* ============ FOOTER ============ */
    footer {
        background: #0f172a;
        color: #cbd5e1;
        padding: 60px 40px 30px;
        margin-top: 80px;
    }
    .footer-inner {
        max-width: 1200px;
        margin: 0 auto;
        display: grid;
        grid-template-columns: 1.6fr 1fr 1fr;
        gap: 40px;
        margin-bottom: 40px;
    }
    .footer-brand {
        display: flex;
        align-items: center;
        gap: 12px;
        font-size: 20px;
        font-weight: 900;
        color: #fff;
        margin-bottom: 14px;
    }
    .footer-brand .logo-icon {
        width: 34px; height: 34px;
        border-radius: 10px;
        font-size: 18px;
    }
    .footer p {
        font-size: 13.5px;
        line-height: 1.7;
        color: #94a3b8;
        max-width: 380px;
    }
    .footer h5 {
        color: #fff;
        font-size: 12px;
        font-weight: 800;
        text-transform: uppercase;
        letter-spacing: 1.2px;
        margin-bottom: 16px;
    }
    .footer ul { list-style: none; }
    .footer li { margin-bottom: 10px; }
    .footer li a {
        color: #94a3b8;
        text-decoration: none;
        font-size: 13.5px;
        font-weight: 500;
        transition: color 0.2s;
    }
    .footer li a:hover { color: #fff; }
    .footer-bottom {
        max-width: 1200px;
        margin: 0 auto;
        padding-top: 24px;
        border-top: 1px solid #1e293b;
        display: flex;
        justify-content: space-between;
        align-items: center;
        flex-wrap: wrap;
        gap: 12px;
        font-size: 12.5px;
        color: #64748b;
    }

    /* ============ RESPONSIVE ============ */
    @media (max-width: 900px) {
        nav { padding: 14px 20px; }
        nav.scrolled { padding: 10px 20px; }
        .nav-links a:not(.nav-cta) { display: none; }

        .hero { padding: 120px 24px 60px; }
        .hero h1 { font-size: 44px; letter-spacing: -2px; }
        .hero p.lead { font-size: 16px; }

        .stats-strip {
            grid-template-columns: repeat(2, 1fr);
            padding: 0 20px;
            margin-top: 50px;
        }
        .stat-box .num { font-size: 24px; }

        section { padding: 70px 20px; }
        .section-head h2 { font-size: 32px; letter-spacing: -1px; }
        .section-head p { font-size: 15px; }

        .roles-grid { grid-template-columns: 1fr; }
        .role-card { padding: 32px 26px; }

        .steps { grid-template-columns: 1fr 1fr; gap: 16px; }

        .cta-banner { padding: 50px 26px; border-radius: 22px; }
        .cta-banner h2 { font-size: 28px; letter-spacing: -0.8px; }
        .cta-banner p { font-size: 15px; }

        .footer-inner { grid-template-columns: 1fr; gap: 30px; }
        footer { padding: 50px 24px 24px; }
    }

    @media (max-width: 520px) {
        .hero h1 { font-size: 36px; }
        .stats-strip { grid-template-columns: 1fr; }
        .steps { grid-template-columns: 1fr; }
        .btn { padding: 13px 22px; font-size: 14px; }
    }
</style>
</head>
<body>

<!-- ============ NAVIGATION ============ -->
<nav id="nav">
    <a href="#top" class="logo">
        <div class="logo-icon">🎟️</div>
        EventHub
    </a>
    <div class="nav-links">
        <a href="#roles">Get Started</a>
        <a href="participants/events.php">Browse Events</a>
        <a href="#features">Features</a>
        <a href="#get-started" class="nav-cta">Create an Event</a>
    </div>
</nav>

<!-- ============ HERO ============ -->
<section class="hero" id="top">
    <div class="hero-badge">
        <span class="dot"></span>
        Your next experience starts here
    </div>

    <h1>
        Find your people.<br>
        <span class="gradient">Make it happen.</span>
    </h1>

    <p class="lead">
        Discover events worth showing up for, or bring your own idea to life.
        EventHub keeps planning, ticketing, and attending simple from the first click.
    </p>

    <div class="hero-actions">
        <a href="#get-started" class="btn btn-primary">
            Explore Events
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor"
                 stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round">
                <line x1="5" y1="12" x2="19" y2="12"/>
                <polyline points="12 5 19 12 12 19"/>
            </svg>
        </a>
        <a href="#roles" class="btn btn-ghost">
            I want to host an event
        </a>
    </div>

    <!-- Stats -->
    <div class="stats-strip">
        <div class="stat-box">
            <div class="num">2</div>
            <div class="label">Roles</div>
        </div>
        <div class="stat-box">
            <div class="num">16</div>
            <div class="label">Core Features</div>
        </div>
        <div class="stat-box">
            <div class="num">100%</div>
            <div class="label">Open Source</div>
        </div>
        <div class="stat-box">
            <div class="num">∞</div>
            <div class="label">Possibilities</div>
        </div>
    </div>
</section>

<!-- ============ ROLES ============ -->
<section class="roles-section" id="roles">
    <div class="container">
        <div class="section-head">
                <span class="kicker">Start here</span>
                <h2>What brings you here?</h2>
                <p>Choose the path that fits what you want to do today.</p>
        </div>

        <div class="roles-grid">
            <!-- Organizer -->
            <a href="organizers/registration.php" class="role-card organizer">
                <div class="role-icon">🎯</div>
                <h3>I want to host</h3>
                <p class="role-desc">
                    Turn your idea into an event, invite your audience, and keep every detail in one place.
                </p>
                <ul class="role-features">
                    <li><span class="check">✓</span> Create &amp; edit events with categories</li>
                    <li><span class="check">✓</span> Sell tickets (VIP, Regular, Early Bird)</li>
                    <li><span class="check">✓</span> Manage participants &amp; check-ins</li>
                    <li><span class="check">✓</span> Send notifications to attendees</li>
                    <li><span class="check">✓</span> Track revenue with charts &amp; reports</li>
                    <li><span class="check">✓</span> Read participant feedback</li>
                </ul>
                <span class="role-cta">
                    Start creating
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor"
                         stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                        <line x1="5" y1="12" x2="19" y2="12"/>
                        <polyline points="12 5 19 12 12 19"/>
                    </svg>
                </span>
            </a>

            <!-- Participant -->
            <a href="participants/events.php" class="role-card participant">
                <div class="role-icon">🎟️</div>
                <h3>I want to attend</h3>
                <p class="role-desc">
                    Find something you love, book your place, and keep your tickets ready for the big day.
                </p>
                <ul class="role-features">
                    <li><span class="check">✓</span> Browse &amp; search events by category</li>
                    <li><span class="check">✓</span> Buy tickets in seconds</li>
                    <li><span class="check">✓</span> Save events to your wishlist</li>
                    <li><span class="check">✓</span> Print your tickets with QR codes</li>
                    <li><span class="check">✓</span> Get real-time notifications</li>
                    <li><span class="check">✓</span> Rate &amp; leave feedback</li>
                </ul>
                <span class="role-cta">
                    Browse events
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor"
                         stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                        <line x1="5" y1="12" x2="19" y2="12"/>
                        <polyline points="12 5 19 12 12 19"/>
                    </svg>
                </span>
            </a>
        </div>
    </div>
</section>

<!-- ============ FEATURES ============ -->
<section id="features">
    <div class="container">
        <div class="section-head">
            <span class="kicker">Everything You Need</span>
            <h2>Packed with powerful features</h2>
            <p>A modern event platform with all the essentials — built to scale.</p>
        </div>

        <div class="features-grid">
            <div class="feature">
                <div class="feature-icon">📅</div>
                <h4>Event Management</h4>
                <p>Create, edit, categorize, and schedule events with full details — dates, venues, descriptions, and images.</p>
            </div>
            <div class="feature">
                <div class="feature-icon">🎟️</div>
                <h4>Ticket System</h4>
                <p>Sell multiple ticket tiers — VIP, Regular, Early Bird — with pricing, stock limits, and payments.</p>
            </div>
            <div class="feature">
                <div class="feature-icon">💰</div>
                <h4>Revenue Analytics</h4>
                <p>Track earnings per event, per ticket type, and per month with interactive charts and exports.</p>
            </div>
            <div class="feature">
                <div class="feature-icon">🔔</div>
                <h4>Notifications</h4>
                <p>Organizers broadcast updates to their attendees. Participants see them in real time.</p>
            </div>
            <div class="feature">
                <div class="feature-icon">⭐</div>
                <h4>Feedback &amp; Ratings</h4>
                <p>Participants rate events and leave comments. Organizers see average ratings and distribution.</p>
            </div>
            <div class="feature">
                <div class="feature-icon">🏷️</div>
                <h4>Stickers &amp; Wishlist</h4>
                <p>Organizers tag events with visual badges. Participants save favorites to their wishlist.</p>
            </div>
        </div>
    </div>
</section>

<!-- ============ HOW IT WORKS ============ -->
<section class="how-section" id="how">
    <div class="container">
        <div class="section-head">
            <span class="kicker">A smoother way to go out</span>
                <h2>From idea to attendance</h2>
                <p>Everything you need, without the maze of extra steps.</p>
        </div>

        <div class="steps">
            <div class="step">
                <div class="step-num">1</div>
                <h4>Create an Account</h4>
                <p>Choose whether you are hosting or attending.</p>
            </div>
            <div class="step">
                <div class="step-num">2</div>
                <h4>Set Up Events</h4>
                <p>Hosts publish the details. Guests find what fits.</p>
            </div>
            <div class="step">
                <div class="step-num">3</div>
                <h4>Buy or Sell Tickets</h4>
                <p>Book a ticket or set up yours for guests.</p>
            </div>
            <div class="step">
                <div class="step-num">4</div>
                <h4>Attend &amp; Engage</h4>
                <p>Show up, enjoy the moment, and share your experience.</p>
            </div>
        </div>
    </div>
</section>

<!-- ============ TECH STACK ============ -->
<section id="tech">
    <div class="container">
        <div class="section-head">
            <span class="kicker">Under the Hood</span>
            <h2>Built with modern technologies</h2>
            <p>Lightweight, fast, and secure — powered by the LAMP stack.</p>
        </div>

        <div class="tech-grid">
            <div class="tech-item">
                <div class="tech-emoji">🐘</div>
                <strong>PHP</strong>
                <span>Server Logic</span>
            </div>
            <div class="tech-item">
                <div class="tech-emoji">🗄️</div>
                <strong>MariaDB</strong>
                <span>Database</span>
            </div>
            <div class="tech-item">
                <div class="tech-emoji">🎨</div>
                <strong>HTML5 &amp; CSS3</strong>
                <span>Interface</span>
            </div>
            <div class="tech-item">
                <div class="tech-emoji">⚡</div>
                <strong>JavaScript</strong>
                <span>Interactivity</span>
            </div>
            <div class="tech-item">
                <div class="tech-emoji">📊</div>
                <strong>Chart.js</strong>
                <span>Analytics</span>
            </div>
            <div class="tech-item">
                <div class="tech-emoji">🔒</div>
                <strong>bcrypt</strong>
                <span>Security</span>
            </div>
        </div>
    </div>
</section>

<!-- ============ CTA ============ -->
<section id="get-started" style="padding-top: 40px;">
    <div class="cta-banner">
        <h2>Make your next plan the one everyone remembers.</h2>
        <p>Explore what is happening nearby or start building your own event today.</p>
        <div class="cta-actions">
            <a href="organizers/registration.php" class="btn">
                🎯 Create an event
            </a>
            <a href="participants/events.php" class="btn">
                🎟️ Find an event
            </a>
        </div>
    </div>
</section>

<!-- ============ FOOTER ============ -->
<footer>
    <div class="footer-inner">
        <div>
            <div class="footer-brand">
                <div class="logo-icon">🎟️</div>
                EventHub
            </div>
            <p>
                A friendly home for people who create memorable events
                and people who love being part of them.
            </p>
        </div>
        <div>
                <h5>For Hosts</h5>
            <ul>
                <li><a href="organizers/registration.php">Create an event</a></li>
                <li><a href="#features">See features</a></li>
            </ul>
        </div>
        <div>
                <h5>For Guests</h5>
            <ul>
                <li><a href="participants/events.php">Browse Events</a></li>
                <li><a href="#how">How it works</a></li>
            </ul>
        </div>
    </div>
    <div class="footer-bottom">
        <span>© <?= $year ?> EventHub. All rights reserved.</span>
        <span>Crafted with ❤️ for event lovers everywhere</span>
    </div>
</footer>

<script>
/* ============ NAVBAR SCROLL EFFECT ============ */
const nav = document.getElementById('nav');
window.addEventListener('scroll', () => {
    nav.classList.toggle('scrolled', window.scrollY > 40);
}, { passive: true });

/* ============ SMOOTH SCROLL FOR ANCHORS ============ */
document.querySelectorAll('a[href^="#"]').forEach(a => {
    a.addEventListener('click', e => {
        const target = document.querySelector(a.getAttribute('href'));
        if (target) {
            e.preventDefault();
            const offset = 80;
            const top = target.getBoundingClientRect().top + window.scrollY - offset;
            window.scrollTo({ top, behavior: 'smooth' });
        }
    });
});

/* ============ REVEAL ON SCROLL ============ */
const observer = new IntersectionObserver(entries => {
    entries.forEach(entry => {
        if (entry.isIntersecting) {
            entry.target.style.animation = 'fadeUp 0.8s ease forwards';
            observer.unobserve(entry.target);
        }
    });
}, { threshold: 0.15 });

document.querySelectorAll(
    '.role-card, .feature, .step, .tech-item, .cta-banner'
).forEach(el => {
    el.style.opacity = '0';
    observer.observe(el);
});
</script>

</body>
</html>