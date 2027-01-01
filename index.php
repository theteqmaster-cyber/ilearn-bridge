<?php
require_once('/var/www/html/ci_guard.php');
header('Cache-Control: no-store, no-cache, must-revalidate');
header('Pragma: no-cache');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>iLearn • Unified NoTak & Zwanane Knowledge Bridge</title>
    <link rel="icon" href="data:image/svg+xml,<svg xmlns=%22http://www.w3.org/2000/svg%22 viewBox=%220 0 100 100%22><text y=%22.9em%22 font-size=%2290%22>📚</text></svg>">
    <script src="assets/marked.min.js"></script>
    <style>
        :root {
            --bg-base: #090d16;
            --bg-surface: #111827;
            --bg-surface-elevated: #1e293b;
            --bg-card: rgba(17, 24, 39, 0.78);
            --border: rgba(255, 255, 255, 0.08);
            --border-highlight: rgba(245, 158, 11, 0.35);
            --accent: #f59e0b;
            --accent-glow: rgba(245, 158, 11, 0.22);
            --notak-color: #fbbf24;
            --notak-bg: rgba(245, 158, 11, 0.14);
            --zwanane-color: #34d399;
            --zwanane-bg: rgba(16, 185, 129, 0.14);
            --okum-color: #a78bfa;
            --okum-bg: rgba(139, 92, 246, 0.16);
            --gnresearch-color: #38bdf8;
            --gnresearch-bg: rgba(56, 189, 248, 0.14);
            --wakina-color: #22d3ee;
            --wakina-bg: rgba(34, 211, 238, 0.14);
            --mboard-color: #fb923c;
            --mboard-bg: rgba(251, 146, 60, 0.15);
            --text-main: #f9fafb;
            --text-muted: #9ca3af;
            --text-dim: #64748b;
            --radius-lg: 16px;
            --radius-md: 10px;
            --radius-sm: 6px;
        }

        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
            font-family: system-ui, -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif;
            -webkit-tap-highlight-color: transparent;
        }

        body {
            background-color: var(--bg-base);
            color: var(--text-main);
            min-height: 100vh;
            display: flex;
            flex-direction: column;
            overflow-x: hidden;
            background-image:
                radial-gradient(circle at 12% 12%, rgba(245, 158, 11, 0.08) 0%, transparent 42%),
                radial-gradient(circle at 88% 18%, rgba(16, 185, 129, 0.07) 0%, transparent 42%),
                radial-gradient(circle at 50% 85%, rgba(99, 102, 241, 0.05) 0%, transparent 45%);
            background-attachment: fixed;
        }

        /* Top Hub Bar */
        .hub-bar {
            background: rgba(13, 18, 30, 0.88);
            backdrop-filter: blur(14px);
            -webkit-backdrop-filter: blur(14px);
            border-bottom: 1px solid var(--border);
            padding: 10px 24px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            position: sticky;
            top: 0;
            z-index: 40;
            gap: 12px;
        }

        .hub-brand-wrap {
            display: flex;
            align-items: center;
            gap: 14px;
        }

        .hub-brand {
            display: flex;
            align-items: center;
            gap: 10px;
            text-decoration: none;
            color: var(--text-main);
        }

        .hub-logo {
            width: 36px;
            height: 36px;
            background: linear-gradient(135deg, #f59e0b, #10b981);
            border-radius: var(--radius-md);
            display: flex;
            align-items: center;
            justify-content: center;
            box-shadow: 0 0 16px rgba(245, 158, 11, 0.25);
            color: #090d16;
            font-weight: 800;
            font-size: 1.15rem;
        }

        .hub-title {
            font-size: 1.15rem;
            font-weight: 800;
            letter-spacing: -0.02em;
        }

        .hub-title span {
            color: var(--accent);
            font-weight: 500;
            margin-left: 4px;
        }

        /* Live Real-Time Bridge Status Indicator */
        .live-bridge-pill {
            display: inline-flex;
            align-items: center;
            gap: 7px;
            padding: 4px 11px;
            border-radius: 999px;
            font-size: 0.72rem;
            font-weight: 700;
            background: rgba(16, 185, 129, 0.12);
            border: 1px solid rgba(16, 185, 129, 0.35);
            color: #34d399;
            letter-spacing: 0.02em;
        }

        .live-dot {
            width: 7px;
            height: 7px;
            border-radius: 50%;
            background: #10b981;
            box-shadow: 0 0 8px #10b981;
            animation: pulseDot 2s infinite ease-in-out;
        }

        @keyframes pulseDot {
            0%, 100% { opacity: 1; transform: scale(1); }
            50% { opacity: 0.45; transform: scale(0.85); }
        }

        .hub-nav {
            display: flex;
            align-items: center;
            gap: 7px;
            flex-wrap: wrap;
        }

        .nav-btn {
            background: rgba(255, 255, 255, 0.05);
            border: 1px solid var(--border);
            color: var(--text-muted);
            padding: 6px 12px;
            border-radius: var(--radius-md);
            text-decoration: none;
            font-size: 0.8rem;
            font-weight: 600;
            display: flex;
            align-items: center;
            gap: 6px;
            transition: all 0.2s ease;
        }

        .nav-btn:hover {
            background: rgba(255, 255, 255, 0.1);
            color: var(--text-main);
            border-color: rgba(255, 255, 255, 0.2);
        }

        .nav-btn.notak-link {
            border-color: rgba(245, 158, 11, 0.35);
            color: #fbbf24;
            background: rgba(245, 158, 11, 0.08);
        }

        .nav-btn.notak-link:hover {
            background: rgba(245, 158, 11, 0.2);
        }

        /* Hero / Controls Section */
        .controls-wrapper {
            max-width: 1360px;
            width: 100%;
            margin: 0 auto;
            padding: 22px 20px 8px;
        }

        .header-stats {
            display: flex;
            align-items: flex-start;
            justify-content: space-between;
            margin-bottom: 18px;
            flex-wrap: wrap;
            gap: 14px;
        }

        .header-headline h1 {
            font-size: 1.65rem;
            font-weight: 800;
            letter-spacing: -0.03em;
            margin-bottom: 4px;
            display: flex;
            align-items: center;
            gap: 10px;
            flex-wrap: wrap;
        }

        .readonly-tag {
            font-size: 0.68rem;
            font-weight: 800;
            text-transform: uppercase;
            letter-spacing: 0.06em;
            padding: 3px 9px;
            border-radius: 6px;
            background: rgba(56, 189, 248, 0.12);
            color: #38bdf8;
            border: 1px solid rgba(56, 189, 248, 0.3);
        }

        .header-headline p {
            color: var(--text-muted);
            font-size: 0.86rem;
        }

        .stats-badges {
            display: flex;
            gap: 8px;
            flex-wrap: wrap;
        }

        .stat-badge {
            background: var(--bg-surface);
            border: 1px solid var(--border);
            padding: 6px 12px;
            border-radius: var(--radius-sm);
            font-size: 0.78rem;
            color: var(--text-muted);
            display: flex;
            align-items: center;
            gap: 6px;
        }

        .stat-badge strong {
            color: var(--accent);
            font-weight: 700;
        }

        .stat-badge.zwanane-stat strong {
            color: var(--zwanane-color);
        }

        /* Bridge Source Filter Row (All Unified vs NoTak vs Zwanane) */
        .bridge-source-row {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            margin-bottom: 14px;
            flex-wrap: wrap;
        }

        .origin-tabs {
            display: flex;
            gap: 8px;
            flex-wrap: wrap;
        }

        .origin-tab {
            background: var(--bg-surface);
            border: 1px solid var(--border);
            color: var(--text-muted);
            padding: 8px 15px;
            border-radius: 10px;
            font-size: 0.82rem;
            font-weight: 700;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            transition: all 0.18s ease;
        }

        .origin-tab:hover {
            color: var(--text-main);
            border-color: rgba(255, 255, 255, 0.22);
        }

        .origin-tab.active[data-origin="ALL"] {
            background: linear-gradient(135deg, rgba(245, 158, 11, 0.18), rgba(16, 185, 129, 0.18));
            color: #ffffff;
            border-color: rgba(245, 158, 11, 0.5);
        }

        .origin-tab.active[data-origin="notak"] {
            background: var(--notak-bg);
            color: var(--notak-color);
            border-color: rgba(245, 158, 11, 0.5);
        }

        .origin-tab.active[data-origin="zwanane"] {
            background: var(--zwanane-bg);
            color: var(--zwanane-color);
            border-color: rgba(16, 185, 129, 0.5);
        }

        .origin-tab.active[data-origin="okum"] {
            background: var(--okum-bg);
            color: var(--okum-color);
            border-color: rgba(139, 92, 246, 0.5);
        }

        .origin-tab.active[data-origin="gnresearch"] {
            background: var(--gnresearch-bg);
            color: var(--gnresearch-color);
            border-color: rgba(56, 189, 248, 0.5);
        }

        .origin-tab.active[data-origin="wakina_write"] {
            background: var(--wakina-bg);
            color: var(--wakina-color);
            border-color: rgba(34, 211, 238, 0.52);
        }

        .origin-tab.active[data-origin="mboard"] {
            background: var(--mboard-bg);
            color: var(--mboard-color);
            border-color: rgba(251, 146, 60, 0.55);
        }

        .origin-count {
            background: rgba(0, 0, 0, 0.35);
            padding: 2px 7px;
            border-radius: 999px;
            font-size: 0.72rem;
        }

        /* Search & Category Pills */
        .search-row {
            display: flex;
            gap: 12px;
            margin-bottom: 14px;
            flex-wrap: wrap;
        }

        .search-box {
            flex: 1;
            min-width: 260px;
            position: relative;
        }

        .search-box input {
            width: 100%;
            background: var(--bg-surface);
            border: 1px solid var(--border);
            color: var(--text-main);
            padding: 11px 36px 11px 40px;
            border-radius: var(--radius-md);
            font-size: 0.92rem;
            outline: none;
            transition: all 0.2s ease;
        }

        .search-box input:focus {
            border-color: var(--accent);
            box-shadow: 0 0 0 3px var(--accent-glow);
        }

        .search-icon {
            position: absolute;
            left: 13px;
            top: 50%;
            transform: translateY(-50%);
            color: var(--text-dim);
            pointer-events: none;
        }

        .category-pills {
            display: flex;
            gap: 8px;
            overflow-x: auto;
            padding-bottom: 4px;
            scrollbar-width: none;
        }

        .category-pills::-webkit-scrollbar { display: none; }

        .cat-pill {
            background: var(--bg-surface);
            border: 1px solid var(--border);
            color: var(--text-muted);
            padding: 8px 15px;
            border-radius: var(--radius-md);
            font-size: 0.8rem;
            font-weight: 600;
            cursor: pointer;
            white-space: nowrap;
            transition: all 0.2s ease;
        }

        .cat-pill:hover {
            color: var(--text-main);
            border-color: rgba(255, 255, 255, 0.2);
        }

        .cat-pill.active {
            background: rgba(245, 158, 11, 0.16);
            color: var(--accent);
            border-color: var(--accent);
        }

        /* Course Selector Ribbon */
        .courses-ribbon {
            display: flex;
            gap: 7px;
            overflow-x: auto;
            padding: 4px 0 14px;
            scrollbar-width: thin;
        }

        .course-chip {
            background: rgba(255, 255, 255, 0.03);
            border: 1px solid var(--border);
            color: var(--text-muted);
            padding: 6px 13px;
            border-radius: 999px;
            font-size: 0.76rem;
            font-weight: 600;
            cursor: pointer;
            white-space: nowrap;
            transition: all 0.2s ease;
            display: flex;
            align-items: center;
            gap: 6px;
        }

        .course-chip:hover {
            background: rgba(255, 255, 255, 0.08);
            color: var(--text-main);
        }

        .course-chip.active {
            background: var(--accent);
            color: #090d16;
            font-weight: 700;
            border-color: var(--accent);
        }

        .course-chip span.count {
            background: rgba(0, 0, 0, 0.28);
            padding: 1px 6px;
            border-radius: 10px;
            font-size: 0.69rem;
        }

        .course-chip.active span.count {
            background: rgba(0, 0, 0, 0.45);
            color: #fff;
        }

        /* Documents Grid */
        .content-area {
            max-width: 1360px;
            width: 100%;
            margin: 0 auto;
            padding: 0 20px 40px;
            flex: 1;
        }

        .docs-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(295px, 1fr));
            gap: 16px;
        }

        .doc-card {
            background: var(--bg-card);
            border: 1px solid var(--border);
            border-radius: var(--radius-lg);
            padding: 16px;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            backdrop-filter: blur(8px);
            -webkit-backdrop-filter: blur(8px);
            transition: all 0.2s ease;
            position: relative;
            overflow: hidden;
        }

        .doc-card:hover {
            transform: translateY(-2px);
            border-color: var(--border-highlight);
            box-shadow: 0 10px 25px -5px rgba(0, 0, 0, 0.55), 0 0 16px rgba(245, 158, 11, 0.14);
        }

        .doc-card.source-zwanane:hover {
            border-color: rgba(16, 185, 129, 0.45);
            box-shadow: 0 10px 25px -5px rgba(0, 0, 0, 0.55), 0 0 16px rgba(16, 185, 129, 0.14);
        }

        .doc-origin-row {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 6px;
            margin-bottom: 10px;
        }

        .origin-badge {
            font-size: 0.66rem;
            font-weight: 800;
            text-transform: uppercase;
            letter-spacing: 0.05em;
            padding: 3px 8px;
            border-radius: 6px;
            display: inline-flex;
            align-items: center;
            gap: 5px;
        }

        .origin-badge.notak {
            background: var(--notak-bg);
            color: var(--notak-color);
            border: 1px solid rgba(245, 158, 11, 0.35);
        }

        .origin-badge.zwanane {
            background: var(--zwanane-bg);
            color: var(--zwanane-color);
            border: 1px solid rgba(16, 185, 129, 0.35);
        }

        .origin-badge.okum {
            background: var(--okum-bg);
            color: var(--okum-color);
            border: 1px solid rgba(139, 92, 246, 0.35);
        }

        .doc-card.source-okum:hover {
            border-color: rgba(139, 92, 246, 0.45);
            box-shadow: 0 10px 25px -5px rgba(0, 0, 0, 0.55), 0 0 16px rgba(139, 92, 246, 0.14);
        }

        .doc-card.source-okum .doc-course {
            color: var(--okum-color);
        }

        .doc-card.source-okum .btn-read {
            background: rgba(139, 92, 246, 0.16);
            color: var(--okum-color);
            border-color: rgba(139, 92, 246, 0.35);
        }

        .doc-card.source-okum .btn-read:hover {
            background: var(--okum-color);
            color: #090d16;
        }

        .origin-badge.gnresearch {
            background: var(--gnresearch-bg);
            color: var(--gnresearch-color);
            border: 1px solid rgba(56, 189, 248, 0.35);
        }

        .doc-card.source-gnresearch:hover {
            border-color: rgba(56, 189, 248, 0.45);
            box-shadow: 0 10px 25px -5px rgba(0, 0, 0, 0.55), 0 0 16px rgba(56, 189, 248, 0.14);
        }

        .doc-card.source-gnresearch .doc-course {
            color: var(--gnresearch-color);
        }

        .doc-card.source-gnresearch .btn-read {
            background: rgba(56, 189, 248, 0.16);
            color: var(--gnresearch-color);
            border-color: rgba(56, 189, 248, 0.35);
        }

        .doc-card.source-gnresearch .btn-read:hover {
            background: var(--gnresearch-color);
            color: #090d16;
        }

        .origin-badge.wakina_write {
            background: var(--wakina-bg);
            color: var(--wakina-color);
            border: 1px solid rgba(34, 211, 238, 0.38);
        }
        .doc-card.source-wakina_write:hover {
            border-color: rgba(34, 211, 238, 0.48);
            box-shadow: 0 10px 25px -5px rgba(0, 0, 0, 0.55), 0 0 16px rgba(34, 211, 238, 0.16);
        }
        .doc-card.source-wakina_write .doc-course { color: var(--wakina-color); }
        .doc-card.source-wakina_write .btn-read {
            background: rgba(34, 211, 238, 0.16);
            color: var(--wakina-color);
            border-color: rgba(34, 211, 238, 0.38);
        }
        .doc-card.source-wakina_write .btn-read:hover {
            background: var(--wakina-color);
            color: #090d16;
        }

        .origin-badge.mboard {
            background: var(--mboard-bg);
            color: var(--mboard-color);
            border: 1px solid rgba(251, 146, 60, 0.42);
        }
        .doc-card.source-mboard:hover {
            border-color: rgba(251, 146, 60, 0.52);
            box-shadow: 0 10px 25px -5px rgba(0, 0, 0, 0.55), 0 0 16px rgba(251, 146, 60, 0.18);
        }
        .doc-card.source-mboard .doc-course { color: var(--mboard-color); }
        .doc-card.source-mboard .btn-read {
            background: rgba(251, 146, 60, 0.16);
            color: var(--mboard-color);
            border-color: rgba(251, 146, 60, 0.4);
        }
        .doc-card.source-mboard .btn-read:hover {
            background: var(--mboard-color);
            color: #090d16;
        }

        .gn-live-chip {
            font-size: 0.62rem;
            font-weight: 800;
            text-transform: uppercase;
            letter-spacing: 0.04em;
            padding: 2px 7px;
            border-radius: 999px;
            background: rgba(16, 185, 129, 0.16);
            color: #34d399;
            border: 1px solid rgba(16, 185, 129, 0.35);
            display: inline-flex;
            align-items: center;
            gap: 4px;
        }

        .gn-live-chip .mini-dot {
            width: 6px;
            height: 6px;
            border-radius: 50%;
            background: #34d399;
            animation: pulseDot 2s infinite ease-in-out;
        }

        .doc-icon.icon-gnproj {
            background: rgba(56, 189, 248, 0.16);
            color: var(--gnresearch-color);
            border-color: rgba(56, 189, 248, 0.35);
        }

        .bridged-pill {
            font-size: 0.64rem;
            font-weight: 700;
            padding: 2px 7px;
            border-radius: 6px;
            background: rgba(99, 102, 241, 0.18);
            color: #a5b4fc;
            border: 1px solid rgba(99, 102, 241, 0.35);
        }

        .doc-time-tag {
            font-size: 0.68rem;
            color: var(--text-dim);
            font-weight: 500;
        }

        .doc-card-top {
            display: flex;
            align-items: flex-start;
            gap: 12px;
            margin-bottom: 10px;
        }

        .doc-icon {
            width: 42px;
            height: 42px;
            border-radius: var(--radius-md);
            display: flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
            font-weight: 800;
            font-size: 0.78rem;
        }

        .icon-pdf { background: rgba(239, 68, 68, 0.15); color: #f87171; border: 1px solid rgba(239, 68, 68, 0.3); }
        .icon-md { background: rgba(59, 130, 246, 0.15); color: #60a5fa; border: 1px solid rgba(59, 130, 246, 0.3); }
        .icon-slide { background: rgba(249, 115, 22, 0.15); color: #fb923c; border: 1px solid rgba(249, 115, 22, 0.3); }
        .icon-doc { background: rgba(168, 85, 247, 0.15); color: #c084fc; border: 1px solid rgba(168, 85, 247, 0.3); }
        .icon-media { background: rgba(16, 185, 129, 0.15); color: #34d399; border: 1px solid rgba(16, 185, 129, 0.3); }
        .icon-other { background: rgba(107, 114, 128, 0.15); color: #9ca3af; border: 1px solid rgba(107, 114, 128, 0.3); }

        .doc-info {
            overflow: hidden;
            flex: 1;
        }

        .doc-course {
            font-size: 0.7rem;
            color: var(--accent);
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.05em;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
            margin-bottom: 2px;
        }

        .doc-card.source-zwanane .doc-course {
            color: var(--zwanane-color);
        }

        .doc-title {
            font-size: 0.94rem;
            font-weight: 650;
            line-height: 1.35;
            color: var(--text-main);
            overflow: hidden;
            display: -webkit-box;
            -webkit-line-clamp: 2;
            -webkit-box-orient: vertical;
            word-break: break-word;
        }

        .doc-submeta {
            font-size: 0.72rem;
            color: var(--text-muted);
            margin-top: 4px;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        .doc-snippet {
            font-size: 0.75rem;
            color: #94a3b8;
            background: rgba(255, 255, 255, 0.03);
            border-left: 2px solid rgba(52, 211, 153, 0.45);
            padding: 6px 9px;
            border-radius: 0 6px 6px 0;
            margin-bottom: 8px;
            overflow: hidden;
            display: -webkit-box;
            -webkit-line-clamp: 2;
            -webkit-box-orient: vertical;
            line-height: 1.4;
        }

        .doc-meta {
            display: flex;
            align-items: center;
            justify-content: space-between;
            font-size: 0.73rem;
            color: var(--text-dim);
            padding-top: 10px;
            border-top: 1px solid rgba(255, 255, 255, 0.05);
            margin-top: 6px;
        }

        .doc-actions {
            display: flex;
            gap: 8px;
            margin-top: 11px;
        }

        .action-btn {
            flex: 1;
            padding: 8px 12px;
            border-radius: var(--radius-sm);
            font-size: 0.79rem;
            font-weight: 650;
            text-align: center;
            cursor: pointer;
            text-decoration: none;
            transition: all 0.18s ease;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 6px;
        }

        .btn-read {
            background: rgba(245, 158, 11, 0.14);
            color: var(--accent);
            border: 1px solid rgba(245, 158, 11, 0.32);
        }

        .doc-card.source-zwanane .btn-read {
            background: rgba(16, 185, 129, 0.14);
            color: var(--zwanane-color);
            border-color: rgba(16, 185, 129, 0.32);
        }

        .btn-read:hover {
            background: var(--accent);
            color: #090d16;
        }

        .doc-card.source-zwanane .btn-read:hover {
            background: var(--zwanane-color);
            color: #090d16;
        }

        .btn-download {
            flex: 0 0 40px;
            background: rgba(255, 255, 255, 0.05);
            color: var(--text-muted);
            border: 1px solid var(--border);
        }

        .btn-download:hover {
            background: rgba(255, 255, 255, 0.12);
            color: var(--text-main);
        }

        /* Empty State */
        .empty-state {
            text-align: center;
            padding: 60px 20px;
            color: var(--text-muted);
        }

        .empty-icon {
            font-size: 3rem;
            margin-bottom: 12px;
            opacity: 0.5;
        }

        /* Live Sync Toast */
        .sync-toast {
            position: fixed;
            bottom: 22px;
            right: 22px;
            background: rgba(15, 23, 42, 0.95);
            border: 1px solid rgba(16, 185, 129, 0.5);
            color: #34d399;
            padding: 10px 16px;
            border-radius: 12px;
            font-size: 0.8rem;
            font-weight: 700;
            box-shadow: 0 12px 30px rgba(0, 0, 0, 0.5);
            z-index: 90;
            display: none;
            align-items: center;
            gap: 8px;
        }

        .sync-toast.show {
            display: inline-flex;
        }

        /* Modal Document Viewer */
        .modal-overlay {
            position: fixed;
            inset: 0;
            background: rgba(0, 0, 0, 0.86);
            backdrop-filter: blur(10px);
            -webkit-backdrop-filter: blur(10px);
            z-index: 100;
            display: none;
            flex-direction: column;
            overflow: hidden;
        }

        .modal-overlay.active {
            display: flex;
        }

        .modal-header {
            padding: 12px 24px;
            background: var(--bg-surface);
            border-bottom: 1px solid var(--border);
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 16px;
        }

        .modal-title-group {
            overflow: hidden;
        }

        .modal-doc-title {
            font-size: 1.05rem;
            font-weight: 700;
            color: var(--text-main);
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        .modal-doc-sub {
            font-size: 0.75rem;
            color: var(--accent);
            font-weight: 600;
        }

        .modal-actions {
            display: flex;
            align-items: center;
            gap: 10px;
            flex-shrink: 0;
        }

        .modal-btn {
            background: rgba(255, 255, 255, 0.06);
            border: 1px solid var(--border);
            color: var(--text-main);
            padding: 6px 14px;
            border-radius: var(--radius-sm);
            font-size: 0.82rem;
            cursor: pointer;
            text-decoration: none;
            display: flex;
            align-items: center;
            gap: 6px;
            transition: all 0.2s ease;
        }

        .modal-btn:hover {
            background: rgba(255, 255, 255, 0.15);
        }

        .modal-btn-close {
            background: rgba(239, 68, 68, 0.15);
            color: #ef4444;
            border-color: rgba(239, 68, 68, 0.3);
        }

        .modal-btn-close:hover {
            background: #ef4444;
            color: #fff;
        }

        .modal-body {
            flex: 1;
            overflow: hidden;
            position: relative;
            background: #06090e;
        }

        .pdf-frame {
            width: 100%;
            height: 100%;
            border: none;
        }

        .image-viewer-wrap {
            width: 100%;
            height: 100%;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 24px;
            overflow: auto;
        }

        .image-viewer-wrap img {
            max-width: 100%;
            max-height: 100%;
            object-fit: contain;
            border-radius: 10px;
            box-shadow: 0 20px 50px rgba(0, 0, 0, 0.65);
        }

        .note-reader-wrap {
            max-width: 900px;
            width: 100%;
            height: 100%;
            margin: 0 auto;
            padding: 30px 24px;
            overflow-y: auto;
            color: #e5e7eb;
            line-height: 1.7;
            font-size: 1.02rem;
        }

        .note-reader-wrap h1 { font-size: 1.9rem; margin-bottom: 16px; color: #fff; border-bottom: 1px solid var(--border); padding-bottom: 8px; }
        .note-reader-wrap h2 { font-size: 1.45rem; margin-top: 24px; margin-bottom: 12px; color: var(--accent); }
        .note-reader-wrap h3 { font-size: 1.2rem; margin-top: 20px; margin-bottom: 10px; color: #f3f4f6; }
        .note-reader-wrap p { margin-bottom: 14px; }
        .note-reader-wrap ul, .note-reader-wrap ol { margin-left: 24px; margin-bottom: 16px; }
        .note-reader-wrap li { margin-bottom: 6px; }
        .note-reader-wrap pre {
            background: #111827;
            border: 1px solid var(--border);
            padding: 16px;
            border-radius: var(--radius-md);
            overflow-x: auto;
            margin-bottom: 16px;
            font-family: monospace;
            font-size: 0.9rem;
        }
        .note-reader-wrap code {
            background: rgba(255, 255, 255, 0.08);
            padding: 2px 6px;
            border-radius: 4px;
            font-family: monospace;
            font-size: 0.9em;
        }
        .note-reader-wrap blockquote {
            border-left: 4px solid var(--accent);
            background: rgba(245, 158, 11, 0.08);
            border-top: 1px solid rgba(245, 158, 11, 0.16);
            border-right: 1px solid rgba(245, 158, 11, 0.16);
            border-bottom: 1px solid rgba(245, 158, 11, 0.16);
            border-radius: 0 10px 10px 0;
            padding: 12px 16px;
            margin: 14px 0 18px;
            color: #e2e8f0;
            font-style: normal;
            line-height: 1.65;
        }
        .note-reader-wrap blockquote p:last-child { margin-bottom: 0; }
        .note-reader-wrap blockquote strong { color: #fbbf24; }
        .note-reader-wrap a {
            color: #38bdf8;
            text-decoration: underline;
            text-underline-offset: 3px;
        }
        .note-reader-wrap a:hover { color: #7dd3fc; }
        .note-reader-wrap hr {
            border: none;
            border-top: 1px solid var(--border);
            margin: 22px 0;
        }
        .note-reader-wrap table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 16px;
        }
        .note-reader-wrap th, .note-reader-wrap td {
            border: 1px solid var(--border);
            padding: 8px 12px;
            text-align: left;
        }
        .note-reader-wrap th {
            background: var(--bg-surface);
            color: var(--accent);
        }

        @media (max-width: 768px) {
            .hub-bar { padding: 10px 14px; }
            .hub-nav span { display: none; }
            .live-bridge-pill span.lbl-full { display: none; }
            .controls-wrapper { padding: 16px 14px 6px; }
            .content-area { padding: 0 14px 30px; }
            .docs-grid { grid-template-columns: 1fr; }
        }
    </style>
</head>
<body>

    <!-- TOP HUB NAVIGATION -->
    <header class="hub-bar">
        <div class="hub-brand-wrap">
            <a href="/" class="hub-brand" title="Gateway Command Hub">
                <div class="hub-logo">📚</div>
                <div class="hub-title">iLearn<span>Bridge</span></div>
            </a>
            <div class="live-bridge-pill" id="liveBridgeIndicator" title="Real-time low-latency watcher active for NoTak StudyVault, Zwanane, Okum, and gnresearch">
                <span class="live-dot"></span>
                <span>LIVE</span>
                <span class="lbl-full">• NoTak ⇄ Zwanane ⇄ Okum ⇄ gnresearch Read-Only Bridge</span>
            </div>
        </div>
        <nav class="hub-nav">
            <a href="/" class="nav-btn" title="Gateway Home">
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="m3 9 9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/><polyline points="9 22 9 12 15 12 15 22"/></svg>
                <span>Gateway</span>
            </a>
            <a href="/nserver/" class="nav-btn notak-link" title="Open NoTak Study Hub (Read/Write)">
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"/><path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z"/></svg>
                <span>NoTak</span>
            </a>
            <a href="/mread/" id="hubMreadLink" class="nav-btn" style="border-color:rgba(16,185,129,0.45);color:#34d399;background:rgba(16,185,129,0.12);" title="Open Cannai • mRead AI Grounded Study Studio">
                <span>⬡</span>
                <span>Cannai mRead</span>
            </a>
            <a href="/qlibrary/" class="nav-btn" style="border-color:rgba(229,185,110,0.45);color:#e5b96e;background:rgba(229,185,110,0.1);" title="Open QLibrary Pirate Ship Reading Sanctuary">
                <span>⚓</span>
                <span>QLibrary</span>
            </a>
            <a href="/mspot/" class="nav-btn" title="MSpot Music">
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M9 18V5l12-2v13"/><circle cx="6" cy="18" r="3"/><circle cx="18" cy="16" r="3"/></svg>
                <span>MSpot</span>
            </a>
            <a href="/mflix/" class="nav-btn" title="MFlix Cinema">
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect width="20" height="15" x="2" y="7" rx="2" ry="2"/><polyline points="17 2 12 7 7 2"/></svg>
                <span>MFlix</span>
            </a>
            <a href="/mshare/" class="nav-btn" title="MShare AirDrop">
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="18" cy="5" r="3"/><circle cx="6" cy="12" r="3"/><circle cx="18" cy="19" r="3"/><line x1="8.59" y1="13.51" x2="15.42" y2="17.49"/><line x1="15.41" y1="6.51" x2="8.59" y2="10.49"/></svg>
                <span>MShare</span>
            </a>
            <a href="/okum/" class="nav-btn" title="Okum Workspace">
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/></svg>
                <span>Okum</span>
            </a>
        </nav>
    </header>

    <!-- CONTROLS & STATS -->
    <div class="controls-wrapper">
        <div class="header-stats">
            <div class="header-headline">
                <h1>
                    Unified Knowledge Library
                    <span class="readonly-tag">Strictly Read-Only</span>
                </h1>
                <p>One real-time library bridging <strong>NoTak StudyVault</strong>, <strong>Zwanane Ulwazi</strong>, <strong>Okum</strong> &amp; <strong>gnresearch</strong> — instant read-only access as files and projects evolve</p>
            </div>
            <div class="stats-badges" id="statsBadges">
                <div class="stat-badge"><strong id="statTotal">--</strong> Total</div>
                <div class="stat-badge"><strong id="statNotak">--</strong> NoTak</div>
                <div class="stat-badge zwanane-stat"><strong id="statZwanane">--</strong> Zwanane</div>
                <div class="stat-badge"><strong id="statOkum" style="color:var(--okum-color);">--</strong> Okum</div>
                <div class="stat-badge"><strong id="statGnresearch" style="color:var(--gnresearch-color);">--</strong> gnresearch</div>
                <div class="stat-badge"><strong id="statCourses">--</strong> Collections</div>
                <div class="stat-badge"><strong id="statPdfs">--</strong> PDFs</div>
                <div class="stat-badge"><strong id="statNotes">--</strong> Notes</div>
            </div>
        </div>

        <!-- ORIGIN BRIDGE TABS (ALL vs NOTAK vs ZWANANE vs OKUM vs WAKINA WRITE vs MBOARD vs GNRESEARCH) -->
        <div class="bridge-source-row">
            <div class="origin-tabs" id="originTabs">
                <button class="origin-tab active" data-origin="ALL">
                    <span>🌐 Unified Library (All 6 Sources)</span>
                    <span class="origin-count" id="tabCountAll">--</span>
                </button>
                <button class="origin-tab" data-origin="mboard">
                    <span>✎ mBoard Notes</span>
                    <span class="origin-count" id="tabCountMboard">--</span>
                </button>
                <button class="origin-tab" data-origin="wakina_write">
                    <span>✍ Wakina Write</span>
                    <span class="origin-count" id="tabCountWakina">--</span>
                </button>
                <button class="origin-tab" data-origin="notak">
                    <span>🟧 NoTak StudyVault</span>
                    <span class="origin-count" id="tabCountNotak">--</span>
                </button>
                <button class="origin-tab" data-origin="zwanane">
                    <span>🟩 Zwanane (Ulwazi &amp; Notes)</span>
                    <span class="origin-count" id="tabCountZwanane">--</span>
                </button>
                <button class="origin-tab" data-origin="okum">
                    <span>🟪 Okum Notes</span>
                    <span class="origin-count" id="tabCountOkum">--</span>
                </button>
                <button class="origin-tab" data-origin="gnresearch">
                    <span>🟦 gnresearch Live</span>
                    <span class="origin-count" id="tabCountGnresearch">--</span>
                </button>
            </div>
        </div>

        <!-- SEARCH & CATEGORY PILLS -->
        <div class="search-row">
            <div class="search-box">
                <svg class="search-icon" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
                <input type="text" id="searchInput" placeholder="Search across NoTak, Zwanane, Okum & gnresearch (projects, titles, courses, notes, stack)..." autocomplete="off">
            </div>
            <div class="category-pills" id="categoryPills">
                <button class="cat-pill active" data-cat="ALL">All Materials</button>
                <button class="cat-pill" data-cat="PDFs">PDF Documents</button>
                <button class="cat-pill" data-cat="Notes">Notes &amp; Lectures</button>
                <button class="cat-pill" data-cat="Slides">Presentations</button>
                <button class="cat-pill" data-cat="Books">Books &amp; Docs</button>
                <button class="cat-pill" data-cat="Media">Images &amp; Media</button>
            </div>
        </div>

        <!-- COURSE FILTER RIBBON -->
        <div class="courses-ribbon" id="coursesRibbon">
            <button class="course-chip active" data-course="ALL">
                <span>ALL COURSES</span>
            </button>
        </div>
    </div>

    <!-- TIMIO 48H TIMELINE STANDARD MIRROR (Non-Intrusive Ambient HUD from Zwanane) -->
    <div style="max-width: 1440px; margin: 0 auto; padding: 12px 24px 0;">
        <div
            data-timio-mirror
            data-endpoint="/reader/api.php?action=timio"
            data-surface="iLearn"
            data-compact="true"
        ></div>
    </div>

    <!-- MAIN CONTENT GRID -->
    <main class="content-area">
        <div class="docs-grid" id="docsGrid"></div>
        <div class="empty-state" id="emptyState" style="display: none;">
            <div class="empty-icon">🔍</div>
            <h3>No matching study documents or notes found</h3>
            <p>Try switching between Unified, NoTak, or Zwanane filters or clearing your search query.</p>
        </div>
    </main>

    <!-- LIVE REAL-TIME SYNC TOAST -->
    <div class="sync-toast" id="syncToast">
        <span class="live-dot"></span>
        <span id="syncToastText">Live Sync: Library updated</span>
    </div>

    <!-- MODAL DOCUMENT VIEWER (STRICTLY READ-ONLY) -->
    <div class="modal-overlay" id="docModal">
        <header class="modal-header">
            <div class="modal-title-group">
                <div class="modal-doc-title" id="modalDocTitle">Document Title</div>
                <div class="modal-doc-sub" id="modalDocSub">Origin • Course</div>
            </div>
            <div class="modal-actions">
                <a href="/mread/" target="_blank" class="modal-btn" id="modalAskCannaiBtn" style="border-color:rgba(16,185,129,0.45);color:#34d399;background:rgba(16,185,129,0.12);" title="Study or Quiz this document with Cannai • mRead">
                    <span>⬡ Ask Cannai</span>
                </a>
                <button type="button" class="modal-btn" id="modalPiLibBtn" onclick="pushActiveToPiLibrary(this)" style="border-color:rgba(244,63,94,0.45);color:#fda4af;background:rgba(244,63,94,0.12);cursor:pointer;" title="Save offline copy to Raspberry Pi Library (up to 25 MB)">
                    <span>🍓 Add to Pi Library</span>
                </button>
                <a href="#" class="modal-btn" id="modalDownloadBtn" target="_blank" download>
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>
                    <span>Download Copy</span>
                </a>
                <button class="modal-btn modal-btn-close" id="modalCloseBtn" onclick="closeDocModal()">
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
                    <span>Close</span>
                </button>
            </div>
        </header>
        <div class="modal-body" id="modalBody"></div>
    </div>

    <script>
        let currentOrigin = 'ALL'; // 'ALL' | 'notak' | 'zwanane' | 'okum' | 'gnresearch'
        let currentCourse = 'ALL';
        let currentCategory = 'ALL';
        let searchQuery = '';
        let searchTimer = null;
        let lastPulseSignature = '';
        let lastPulseMtimes = { notak: 0, zwanane: 0, okum: 0, gnresearch: 0, mboard: 0 };
        let activeModalItem = null;

        function formatBytes(bytes) {
            if (!bytes || bytes === 0) return '0 B';
            const k = 1024;
            const sizes = ['B', 'KB', 'MB', 'GB'];
            const i = Math.floor(Math.log(bytes) / Math.log(k));
            return parseFloat((bytes / Math.pow(k, i)).toFixed(1)) + ' ' + sizes[i];
        }

        function formatRelTime(ts) {
            if (!ts) return '';
            const diff = Math.max(0, Math.floor(Date.now() / 1000) - ts);
            if (diff < 60) return 'Just now';
            if (diff < 3600) return Math.floor(diff / 60) + 'm ago';
            if (diff < 86400) return Math.floor(diff / 3600) + 'h ago';
            if (diff < 86400 * 30) return Math.floor(diff / 86400) + 'd ago';
            const d = new Date(ts * 1000);
            return d.toLocaleDateString(undefined, { month: 'short', day: 'numeric' });
        }

        function escapeHtml(text) {
            const map = { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' };
            return String(text ?? '').replace(/[&<>"']/g, m => map[m]);
        }

        function showSyncToast(msg) {
            const toast = document.getElementById('syncToast');
            const txt = document.getElementById('syncToastText');
            txt.textContent = msg;
            toast.classList.add('show');
            clearTimeout(window._syncToastTimer);
            window._syncToastTimer = setTimeout(() => toast.classList.remove('show'), 3200);
        }

        async function loadStats() {
            try {
                const res = await fetch('api.php?action=stats');
                const data = await res.json();
                if (data.success) {
                    if (data.signature) lastPulseSignature = data.signature;
                    document.getElementById('statTotal').textContent = data.total_docs.toLocaleString();
                    document.getElementById('statNotak').textContent = data.vault_docs.toLocaleString();
                    document.getElementById('statZwanane').textContent = data.zwanane_docs.toLocaleString();
                    if (document.getElementById('statOkum') && data.okum_docs !== undefined) {
                        document.getElementById('statOkum').textContent = data.okum_docs.toLocaleString();
                    }
                    if (document.getElementById('statGnresearch') && data.gnresearch_docs !== undefined) {
                        document.getElementById('statGnresearch').textContent = data.gnresearch_docs.toLocaleString();
                    }
                    document.getElementById('statCourses').textContent = data.courses_count;
                    document.getElementById('statPdfs').textContent = data.pdfs_count;
                    document.getElementById('statNotes').textContent = data.notes_count;

                    document.getElementById('tabCountAll').textContent = data.total_docs.toLocaleString();
                    document.getElementById('tabCountNotak').textContent = data.vault_docs.toLocaleString();
                    document.getElementById('tabCountZwanane').textContent = data.zwanane_docs.toLocaleString();
                    if (document.getElementById('tabCountOkum') && data.okum_docs !== undefined) {
                        document.getElementById('tabCountOkum').textContent = data.okum_docs.toLocaleString();
                    }
                    if (document.getElementById('tabCountGnresearch') && data.gnresearch_docs !== undefined) {
                        document.getElementById('tabCountGnresearch').textContent = data.gnresearch_docs.toLocaleString();
                    }
                    if (document.getElementById('tabCountWakina') && data.wakina_write_docs !== undefined) {
                        document.getElementById('tabCountWakina').textContent = data.wakina_write_docs.toLocaleString();
                    }
                    if (document.getElementById('tabCountMboard') && data.mboard_docs !== undefined) {
                        document.getElementById('tabCountMboard').textContent = data.mboard_docs.toLocaleString();
                    }
                }
            } catch (e) {
                console.error('Stats load error', e);
            }
        }

        async function loadCourses() {
            try {
                const res = await fetch(`api.php?action=courses&origin=${encodeURIComponent(currentOrigin)}`);
                const data = await res.json();
                if (data.success && data.courses) {
                    const ribbon = document.getElementById('coursesRibbon');
                    const existsCurrent = data.courses.some(c => c.name.toLowerCase() === currentCourse.toLowerCase());
                    if (currentCourse !== 'ALL' && !existsCurrent) {
                        currentCourse = 'ALL';
                    }

                    const html = [
                        `<button class="course-chip ${currentCourse === 'ALL' ? 'active' : ''}" data-course="ALL">
                            <span>ALL COURSES</span>
                        </button>`
                    ];
                    data.courses.forEach(c => {
                        const isActive = currentCourse.toLowerCase() === c.name.toLowerCase();
                        html.push(`
                            <button class="course-chip ${isActive ? 'active' : ''}" data-course="${escapeHtml(c.name)}">
                                <span>${escapeHtml(c.name)}</span>
                                <span class="count">${c.count}</span>
                            </button>
                        `);
                    });
                    ribbon.innerHTML = html.join('');

                    const updateMreadLink = () => {
                        const lnk = document.getElementById('hubMreadLink');
                        if (!lnk) return;
                        lnk.href = (currentCourse && currentCourse !== 'ALL')
                            ? `/mread/?course=${encodeURIComponent(currentCourse)}`
                            : '/mread/';
                    };
                    updateMreadLink();

                    ribbon.querySelectorAll('.course-chip').forEach(btn => {
                        btn.addEventListener('click', () => {
                            ribbon.querySelectorAll('.course-chip').forEach(b => b.classList.remove('active'));
                            btn.classList.add('active');
                            currentCourse = btn.dataset.course;
                            updateMreadLink();
                            loadDocs();
                        });
                    });
                }
            } catch (e) {
                console.error('Courses load error', e);
            }
        }

        async function loadDocs() {
            const grid = document.getElementById('docsGrid');
            const emptyState = document.getElementById('emptyState');

            try {
                const initialOpen = new URLSearchParams(window.location.search).get('open');
                const params = new URLSearchParams({
                    action: 'docs',
                    origin: currentOrigin,
                    course: currentCourse,
                    cat: currentCategory,
                    search: searchQuery,
                    limit: initialOpen ? '1200' : '250'
                });
                const res = await fetch(`api.php?${params.toString()}`);
                const data = await res.json();
                if (data.signature) lastPulseSignature = data.signature;

                if (!data.items || data.items.length === 0) {
                    grid.innerHTML = '';
                    emptyState.style.display = 'block';
                    return;
                }

                emptyState.style.display = 'none';
                grid.innerHTML = data.items.map(doc => {
                    const ext = (doc.extension || '').toLowerCase();
                    let iconClass = 'icon-other';
                    let iconText = (ext || 'DOC').toUpperCase().slice(0, 5);
                    const isPdf = (ext === 'pdf');
                    const isImage = ['jpg', 'jpeg', 'png', 'webp', 'gif', 'svg'].includes(ext);
                    const isNote = ['md', 'txt', 'markdown', 'html', 'json', 'py', 'sh', 'sql', 'css', 'js', 'java', 'c', 'cpp'].includes(ext);

                    const isGnProject = Boolean(doc.gn_is_project);
                    if (isGnProject) {
                        iconClass = 'icon-gnproj';
                        iconText = 'LIVE';
                    } else if (isPdf) {
                        iconClass = 'icon-pdf';
                        iconText = 'PDF';
                    } else if (isNote) {
                        iconClass = 'icon-md';
                        iconText = 'NOTE';
                    } else if (['pptx', 'ppt'].includes(ext)) {
                        iconClass = 'icon-slide';
                        iconText = 'SLIDE';
                    } else if (['docx', 'doc', 'xlsx', 'xls', 'epub'].includes(ext)) {
                        iconClass = 'icon-doc';
                        iconText = ext.toUpperCase().slice(0, 4);
                    } else if (isImage) {
                        iconClass = 'icon-media';
                        iconText = 'IMG';
                    }

                    const isZwanane = (doc.source === 'zwanane');
                    const isOkum = (doc.source === 'okum');
                    const isGnresearch = (doc.source === 'gnresearch');
                    const isWakina = (doc.source === 'wakina_write');
                    const isMboard = (doc.source === 'mboard');
                    const originBadgeClass = isMboard ? 'mboard' : (isWakina ? 'wakina_write' : (isGnresearch ? 'gnresearch' : (isOkum ? 'okum' : (isZwanane ? 'zwanane' : 'notak'))));
                    const originIcon = isMboard ? '✎' : (isWakina ? '✍' : (isGnresearch ? '🟦' : (isOkum ? '🟪' : (isZwanane ? '🟩' : '🟧'))));
                    const originLabel = escapeHtml(doc.source_label || (isMboard ? 'mBoard Notes' : (isWakina ? 'Wakina Write' : (isGnresearch ? 'gnresearch Live' : (isOkum ? 'Okum Notes' : (isZwanane ? 'Zwanane' : 'NoTak Vault'))))));

                    const safeId = escapeHtml(doc.id);
                    const safeTitle = escapeHtml(doc.title);
                    const safeCourse = escapeHtml(doc.course || 'GENERAL');
                    const safeSourceLbl = originLabel;

                    let actionType = 'stream';
                    let btnLabel = 'View File';
                    if (isGnProject) {
                        actionType = 'note';
                        btnLabel = 'Open Dossier';
                    } else if (isNote) {
                        actionType = 'note';
                        btnLabel = 'Read Note';
                    } else if (isPdf) {
                        actionType = 'pdf';
                        btnLabel = 'Read PDF';
                    } else if (isImage) {
                        actionType = 'image';
                        btnLabel = 'View Image';
                    }

                    const downloadUrl = `api.php?action=serve&id=${encodeURIComponent(doc.id)}&download=1`;

                    const subMetaParts = [];
                    if (doc.lecturer) subMetaParts.push('👤 ' + escapeHtml(doc.lecturer));
                    if (doc.topic) subMetaParts.push('🏷️ ' + escapeHtml(doc.topic));
                    const subMetaHtml = subMetaParts.length
                        ? `<div class="doc-submeta">${subMetaParts.join(' • ')}</div>`
                        : '';

                    const snippetHtml = doc.snippet
                        ? `<div class="doc-snippet">${escapeHtml(doc.snippet)}</div>`
                        : '';

                    const liveStatusChip = isGnProject
                        ? `<span class="gn-live-chip" title="Live read-only mirror of gnresearch project"><span class="mini-dot"></span>${escapeHtml((doc.gn_status || 'live').toUpperCase())}${doc.gn_completion !== null && doc.gn_completion !== undefined ? ' ' + escapeHtml(doc.gn_completion) + '%' : ''}</span>`
                        : '';

                    const bridgedHtml = doc.bridged_both
                        ? `<span class="bridged-pill" title="Present across multiple bridged sources">🔗 Bridged</span>`
                        : '';

                    return `
                        <div class="doc-card source-${escapeHtml(doc.source)}">
                            <div>
                                <div class="doc-origin-row">
                                    <div style="display:flex;align-items:center;gap:6px;flex-wrap:wrap;">
                                        <span class="origin-badge ${originBadgeClass}">${originIcon} ${originLabel}</span>
                                        ${liveStatusChip}
                                        ${bridgedHtml}
                                    </div>
                                    <span class="doc-time-tag">${formatRelTime(doc.updated_at)}</span>
                                </div>
                                <div class="doc-card-top">
                                    <div class="doc-icon ${iconClass}">${iconText}</div>
                                    <div class="doc-info">
                                        <div class="doc-course">${safeCourse}</div>
                                        <div class="doc-title" title="${safeTitle}">${safeTitle}</div>
                                        ${subMetaHtml}
                                    </div>
                                </div>
                                ${snippetHtml}
                            </div>
                            <div>
                                <div class="doc-meta">
                                    <span>${escapeHtml(doc.raw_category || doc.category || 'Material')}</span>
                                    <span>${formatBytes(doc.size)}</span>
                                </div>
                                <div class="doc-actions">
                                    <button class="action-btn btn-read"
                                        data-id="${safeId}"
                                        data-type="${actionType}"
                                        data-title="${safeTitle}"
                                        data-course="${safeCourse}"
                                        data-sub="${safeSourceLbl} • ${safeCourse}"
                                        onclick="openItemFromBtn(this)">
                                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M2 3h6a4 4 0 0 1 4 4v14a3 3 0 0 0-3-3H2z"/><path d="M22 3h-6a4 4 0 0 0-4 4v14a3 3 0 0 1 3-3h7z"/></svg>
                                        <span>${btnLabel}</span>
                                    </button>
                                    <button class="action-btn btn-download"
                                        type="button"
                                        data-id="${safeId}"
                                        onclick="pushItemToPiLibrary('${safeId}', this)"
                                        title="Add to Pi Library (Offline Raspberry Pi Vault, max 25 MB)"
                                        style="border-color:rgba(244,63,94,0.35);color:#fda4af;background:rgba(244,63,94,0.10);">
                                        <span>🍓</span>
                                    </button>
                                    <a class="action-btn btn-download" href="${downloadUrl}" title="Download (${escapeHtml(doc.file_name)})">
                                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>
                                    </a>
                                </div>
                            </div>
                        </div>
                    `;
                }).join('');
            } catch (e) {
                console.error('Docs load error', e);
            }
        }

        function openItemFromBtn(btn) {
            const id = btn.dataset.id;
            const type = btn.dataset.type;
            const title = btn.dataset.title;
            const course = btn.dataset.course || '';
            const sub = btn.dataset.sub;
            activeModalItem = { id, type, title, sub };

            const askBtn = document.getElementById('modalAskCannaiBtn');
            if (askBtn) {
                const qs = new URLSearchParams();
                if (course && course !== 'ALL') qs.set('course', course);
                qs.set('doc', id);
                askBtn.href = `/mread/?${qs.toString()}`;
            }

            if (type === 'note') {
                openNoteViewer(id, title, sub);
            } else if (type === 'image') {
                openImageViewer(id, title, sub);
            } else {
                openStreamViewer(id, title, sub);
            }
        }

        function openStreamViewer(id, title, sub) {
            const modal = document.getElementById('docModal');
            const body = document.getElementById('modalBody');
            document.getElementById('modalDocTitle').textContent = title;
            document.getElementById('modalDocSub').textContent = sub + ' • Read-Only Stream';
            const streamUrl = `api.php?action=serve&id=${encodeURIComponent(id)}`;
            document.getElementById('modalDownloadBtn').href = `${streamUrl}&download=1`;

            body.innerHTML = `<iframe class="pdf-frame" src="${streamUrl}"></iframe>`;
            modal.classList.add('active');
            document.body.style.overflow = 'hidden';
        }

        function openImageViewer(id, title, sub) {
            const modal = document.getElementById('docModal');
            const body = document.getElementById('modalBody');
            document.getElementById('modalDocTitle').textContent = title;
            document.getElementById('modalDocSub').textContent = sub + ' • Image Preview';
            const streamUrl = `api.php?action=serve&id=${encodeURIComponent(id)}`;
            document.getElementById('modalDownloadBtn').href = `${streamUrl}&download=1`;

            body.innerHTML = `<div class="image-viewer-wrap"><img src="${streamUrl}" alt="${escapeHtml(title)}"></div>`;
            modal.classList.add('active');
            document.body.style.overflow = 'hidden';
        }

        async function openNoteViewer(id, title, sub) {
            const modal = document.getElementById('docModal');
            const body = document.getElementById('modalBody');
            document.getElementById('modalDocTitle').textContent = title;
            document.getElementById('modalDocSub').textContent = sub + ' • Read-Only Note';
            const dlUrl = `api.php?action=serve&id=${encodeURIComponent(id)}&download=1`;
            document.getElementById('modalDownloadBtn').href = dlUrl;

            body.innerHTML = '<div class="note-reader-wrap"><p style="color:var(--text-muted)">Loading content...</p></div>';
            modal.classList.add('active');
            document.body.style.overflow = 'hidden';

            try {
                const res = await fetch(`api.php?action=note_content&id=${encodeURIComponent(id)}`);
                const data = await res.json();
                if (data.success) {
                    const ext = (data.extension || 'md').toLowerCase();
                    let rendered = '';
                    if (['md', 'markdown', 'txt'].includes(ext) && typeof marked !== 'undefined' && marked.parse) {
                        rendered = marked.parse(data.content, { gfm: true, breaks: true });
                    } else if (ext === 'html') {
                        rendered = data.content;
                    } else {
                        rendered = `<pre><code>${escapeHtml(data.content)}</code></pre>`;
                    }
                    body.innerHTML = `<div class="note-reader-wrap">${rendered}</div>`;
                    body.querySelectorAll('.note-reader-wrap a').forEach(a => { a.target = '_blank'; a.rel = 'noopener'; });
                } else {
                    body.innerHTML = `<div class="note-reader-wrap"><p style="color:#ef4444">${escapeHtml(data.error || 'Failed to read note.')}</p></div>`;
                }
            } catch (e) {
                body.innerHTML = `<div class="note-reader-wrap"><p style="color:#ef4444">Error loading note: ${escapeHtml(e.message)}</p></div>`;
            }
        }

        function closeDocModal() {
            const modal = document.getElementById('docModal');
            const body = document.getElementById('modalBody');
            body.innerHTML = '';
            modal.classList.remove('active');
            document.body.style.overflow = '';
            activeModalItem = null;
        }

        // Real-Time Low-Latency Watcher: Polls api.php?action=pulse every 3 seconds
        async function checkRealTimePulse() {
            try {
                const res = await fetch('api.php?action=pulse');
                const data = await res.json();
                if (data.success && data.signature) {
                    const nextMtimes = {
                        notak: Number(data.notak_mtime || 0),
                        zwanane: Number(data.zwanane_mtime || 0),
                        okum: Number(data.okum_mtime || 0),
                        gnresearch: Number(data.gnresearch_mtime || 0),
                        mboard: Number(data.mboard_reads_mtime || 0),
                    };
                    if (lastPulseSignature && data.signature !== lastPulseSignature) {
                        const changedSources = [];
                        if (nextMtimes.mboard !== lastPulseMtimes.mboard) changedSources.push('mBoard');
                        if (nextMtimes.gnresearch !== lastPulseMtimes.gnresearch) changedSources.push('gnresearch');
                        if (nextMtimes.notak !== lastPulseMtimes.notak) changedSources.push('NoTak');
                        if (nextMtimes.zwanane !== lastPulseMtimes.zwanane) changedSources.push('Zwanane');
                        if (nextMtimes.okum !== lastPulseMtimes.okum) changedSources.push('Okum');
                        lastPulseSignature = data.signature;
                        lastPulseMtimes = nextMtimes;
                        await Promise.all([loadStats(), loadCourses(), loadDocs()]);
                        if (activeModalItem && activeModalItem.type === 'note') {
                            openNoteViewer(activeModalItem.id, activeModalItem.title, activeModalItem.sub);
                        }
                        const who = changedSources.length ? changedSources.join(' + ') : 'bridged sources';
                        showSyncToast(`⚡ Live Sync: Picked up latest changes from ${who}`);
                    } else {
                        lastPulseSignature = data.signature;
                        lastPulseMtimes = nextMtimes;
                    }
                }
            } catch (_) {}
        }

        window.addEventListener('keydown', (e) => {
            if (e.key === 'Escape') closeDocModal();
        });

        document.getElementById('searchInput').addEventListener('input', (e) => {
            clearTimeout(searchTimer);
            searchTimer = setTimeout(() => {
                searchQuery = e.target.value.trim();
                loadDocs();
            }, 180);
        });

        document.querySelectorAll('.origin-tab').forEach(btn => {
            btn.addEventListener('click', () => {
                document.querySelectorAll('.origin-tab').forEach(b => b.classList.remove('active'));
                btn.classList.add('active');
                currentOrigin = btn.dataset.origin;
                loadCourses();
                loadDocs();
            });
        });

        document.querySelectorAll('.cat-pill').forEach(btn => {
            btn.addEventListener('click', () => {
                document.querySelectorAll('.cat-pill').forEach(b => b.classList.remove('active'));
                btn.classList.add('active');
                currentCategory = btn.dataset.cat;
                loadDocs();
            });
        });

        async function pushItemToPiLibrary(id, btnEl) {
            if (!id) return;
            const prevHtml = btnEl ? btnEl.innerHTML : '';
            if (btnEl) {
                btnEl.disabled = true;
                btnEl.innerHTML = '<span>⏳</span>';
            }
            try {
                const res = await fetch('api.php?action=push_to_pi_library', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ id })
                });
                const data = await res.json();
                if (data && data.success) {
                    showSyncToast('✓ Added to Wakina Offline Library!');
                    if (btnEl) {
                        btnEl.innerHTML = btnEl.id === 'modalPiLibBtn' ? '<span>✓ In Wakina Library</span>' : '<span>✓</span>';
                        setTimeout(() => { if (btnEl) btnEl.innerHTML = prevHtml; }, 2200);
                    }
                } else {
                    showSyncToast('⚠️ ' + ((data && data.error) || 'Wakina offline or unreachable'));
                    if (btnEl) btnEl.innerHTML = prevHtml;
                }
            } catch (err) {
                showSyncToast('⚠️ Could not reach Wakina on Wi-Fi');
                if (btnEl) btnEl.innerHTML = prevHtml;
            } finally {
                if (btnEl) btnEl.disabled = false;
            }
        }

        function pushActiveToPiLibrary(btnEl) {
            if (activeModalItem && activeModalItem.id) {
                pushItemToPiLibrary(activeModalItem.id, btnEl);
            }
        }

        window.addEventListener('focus', () => checkRealTimePulse());

        window.addEventListener('DOMContentLoaded', async () => {
            const urlParams = new URLSearchParams(window.location.search);
            const initOrigin = urlParams.get('origin');
            if (initOrigin) {
                const tabBtn = document.querySelector(`.origin-tab[data-origin="${initOrigin}"]`);
                if (tabBtn) {
                    document.querySelectorAll('.origin-tab').forEach(b => b.classList.remove('active'));
                    tabBtn.classList.add('active');
                    currentOrigin = initOrigin;
                }
            }
            loadStats();
            loadCourses();
            await loadDocs();
            const openId = urlParams.get('open');
            if (openId) {
                const btn = [...document.querySelectorAll('.btn-read')].find(b => b.dataset.id === openId);
                if (btn) openItemFromBtn(btn);
            }
            setInterval(checkRealTimePulse, 3000);
        });
    </script>
    <script src="/timio_strip.js?v=12" defer></script>
</body>
</html>
