<?php
require_once __DIR__ . '/functions.php';
if (file_exists(__DIR__ . '/claim_group_helper.php')) { require_once __DIR__ . '/claim_group_helper.php'; }
if (file_exists(__DIR__ . '/action_read_helper.php')) { require_once __DIR__ . '/action_read_helper.php'; }
if (file_exists(__DIR__ . '/feedback_helper.php')) { require_once __DIR__ . '/feedback_helper.php'; }

$user = current_user();
$currentPage = basename($_SERVER['SCRIPT_NAME'] ?? '');

$myOpenActionsCount = ($user && function_exists('my_unread_open_action_count')) ? my_unread_open_action_count((int)$user['id']) : ($user ? my_open_action_count((int)$user['id']) : 0);
$myCriticalActionsCount = ($user && function_exists('my_unread_critical_action_count')) ? my_unread_critical_action_count((int)$user['id']) : ($user ? my_critical_action_count((int)$user['id']) : 0);
$feedbackOpenCount = ($user && is_admin() && function_exists('feedback_open_count')) ? feedback_open_count() : 0;

$locationsEnabled = $user ? locations_enabled() : false;
$allowedLocations = $locationsEnabled ? user_allowed_locations((int)$user['id']) : [];
$selectedLocationId = $locationsEnabled ? selected_location_id() : null;
$selectedLocation = $locationsEnabled ? selected_location() : null;

$navUserInitial = '';
if ($user) {
    $navUserName = trim((string)($user['name'] ?? ''));
    if ($navUserName !== '') {
        $navUserInitial = function_exists('mb_substr')
            ? mb_strtoupper(mb_substr($navUserName, 0, 1, 'UTF-8'), 'UTF-8')
            : strtoupper(substr($navUserName, 0, 1));
    }
}

function nav_active(string $page, string $currentPage): string { return $page === $currentPage ? ' active' : ''; }
function nav_active_any(array $pages, string $currentPage): string { return in_array($currentPage, $pages, true) ? ' active' : ''; }

function can_view_analytics_nav(?array $user = null): bool
{
    if (!$user) {
        $user = current_user();
    }

    if (!$user) {
        return false;
    }

    $role = strtolower(trim((string)($user['role'] ?? '')));

    return in_array($role, [
        'admin',
        'quality',
        'qualität',
        'qualitaet',
        'management',
        'managment',
        'betriebsmanagement',
        'betriebsmanagment',
    ], true);
}

$adminPages = [
    'users.php',
    'user_form.php',
    'locations.php',
    '8d_catalog_admin.php',
    'close_review_admin.php',
    'partner_catalog_admin.php',
    'location_save.php',
    'groups.php',
    'group_form.php',
    'group_save.php',
    'group_delete.php',
    'action_escalation_run.php',
    'audit_log.php',
    'step_templates.php',
    'step_template_compare.php',
    'feedback_admin.php',
];
?>
<!doctype html>
<html lang="de">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e(APP_NAME) ?></title>

    <link rel="icon" type="image/png" href="assets/logo-reklamation8d-light-icon.png?v=60">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="assets/style.css" rel="stylesheet">
    <link href="assets/css/8d-app.css" rel="stylesheet">
    <link href="assets/css/feedback.css?v=1" rel="stylesheet">
    <script defer src="assets/js/feedback.js?v=1"></script>

    <style>
        /* ================================================================
           Apple Navigation – global, bewusst nur auf Header-Komponenten
           ================================================================ */
        :root {
            --apple-nav-blue: #0a84ff;
            --apple-nav-ink: #111827;
            --apple-nav-muted: #64748b;
            --apple-nav-line: rgba(15, 23, 42, .09);
            --apple-nav-glass: rgba(255, 255, 255, .78);
            --apple-nav-glass-strong: rgba(255, 255, 255, .91);
        }

        .navbar.app-navbar-modern {
            min-height: auto;
            padding: .62rem .8rem .18rem;
            background: transparent !important;
            border: 0;
            box-shadow: none;
            backdrop-filter: none;
            -webkit-backdrop-filter: none;
            z-index: 1045;
            transition: padding .24s ease;
        }

        .app-navbar-modern > .container-fluid {
            width: min(100%, 1860px);
            min-height: 62px;
            margin: 0 auto;
            padding: .42rem .55rem;
            gap: .45rem;
            border: 1px solid var(--apple-nav-line);
            border-radius: 22px;
            background:
                linear-gradient(180deg, rgba(255,255,255,.92), rgba(255,255,255,.76));
            box-shadow:
                0 14px 38px rgba(15, 23, 42, .09),
                inset 0 1px 0 rgba(255,255,255,.92);
            backdrop-filter: saturate(180%) blur(22px);
            -webkit-backdrop-filter: saturate(180%) blur(22px);
            transition: min-height .24s ease, background .24s ease, box-shadow .24s ease, border-color .24s ease;
        }

        .navbar.app-navbar-modern.is-scrolled {
            padding-top: .28rem;
        }

        .navbar.app-navbar-modern.is-scrolled > .container-fluid {
            min-height: 56px;
            background: rgba(255,255,255,.88);
            border-color: rgba(15, 23, 42, .12);
            box-shadow:
                0 16px 42px rgba(15, 23, 42, .12),
                inset 0 1px 0 rgba(255,255,255,.95);
        }

        .app-brand {
            margin-right: .35rem;
            padding: .1rem .25rem;
            border-radius: 14px;
            transition: transform .18s ease, opacity .18s ease;
        }

        .app-brand:hover,
        .app-brand:focus-visible {
            transform: translateY(-1px);
            opacity: .88;
        }

        .app-brand-logo {
            width: 224px;
            height: 46px;
        }

        .app-navbar-modern .navbar-nav {
            gap: .14rem;
        }

        .app-navbar-modern .nav-link {
            position: relative;
            min-height: 40px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: .58rem .76rem;
            border: 1px solid transparent;
            border-radius: 13px;
            color: #374151;
            font-size: .91rem;
            font-weight: 680;
            letter-spacing: -.01em;
            transition: color .18s ease, background .18s ease, border-color .18s ease, transform .18s ease, box-shadow .18s ease;
        }

        .app-navbar-modern .nav-link:hover,
        .app-navbar-modern .nav-link:focus-visible {
            color: var(--apple-nav-ink);
            background: rgba(15, 23, 42, .045);
            border-color: rgba(15, 23, 42, .055);
            transform: translateY(-1px);
            outline: none;
        }

        .app-navbar-modern .nav-link.active {
            color: #075bb5;
            background: rgba(10, 132, 255, .10);
            border-color: rgba(10, 132, 255, .16);
            box-shadow: inset 0 1px 0 rgba(255,255,255,.8);
        }

        .app-navbar-modern .nav-link.active::after {
            content: "";
            position: absolute;
            left: 50%;
            bottom: 4px;
            width: 5px;
            height: 5px;
            border-radius: 999px;
            background: var(--apple-nav-blue);
            transform: translateX(-50%);
            box-shadow: 0 0 0 3px rgba(10,132,255,.08);
        }

        .app-navbar-modern .nav-link.nav-cta,
        .app-navbar-modern .nav-link.nav-cta.active {
            color: #fff;
            background: linear-gradient(180deg, #188cff 0%, #0675e8 100%);
            border-color: rgba(0, 92, 190, .18);
            box-shadow:
                0 8px 18px rgba(10,132,255,.22),
                inset 0 1px 0 rgba(255,255,255,.26);
        }

        .app-navbar-modern .nav-link.nav-cta::after {
            display: none;
        }

        .app-navbar-modern .nav-link.nav-cta:hover,
        .app-navbar-modern .nav-link.nav-cta:focus-visible {
            color: #fff;
            background: linear-gradient(180deg, #2594ff 0%, #0879ea 100%);
            transform: translateY(-1px);
            box-shadow:
                0 11px 23px rgba(10,132,255,.28),
                inset 0 1px 0 rgba(255,255,255,.30);
        }

        .nav-action-badge {
            top: -.12rem;
            right: -.38rem;
            min-width: 19px;
            height: 19px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: 0 .34rem;
            border: 2px solid rgba(255,255,255,.95);
            font-size: .62rem;
            font-weight: 800;
            box-shadow: 0 5px 12px rgba(15,23,42,.18);
        }

        .app-navbar-modern .dropdown-menu {
            margin-top: .5rem !important;
            padding: .5rem;
            border: 1px solid rgba(15,23,42,.09);
            border-radius: 17px;
            background: rgba(255,255,255,.94);
            box-shadow: 0 22px 52px rgba(15,23,42,.16);
            backdrop-filter: saturate(180%) blur(22px);
            -webkit-backdrop-filter: saturate(180%) blur(22px);
        }

        .app-navbar-modern .dropdown-item {
            padding: .62rem .72rem;
            border: 1px solid transparent;
            border-radius: 11px;
            color: #334155;
            font-size: .91rem;
            font-weight: 620;
            transition: background .15s ease, color .15s ease, border-color .15s ease, transform .15s ease;
        }

        .app-navbar-modern .dropdown-item:hover,
        .app-navbar-modern .dropdown-item:focus {
            color: #0f172a;
            background: rgba(15,23,42,.045);
            border-color: rgba(15,23,42,.05);
            transform: translateX(2px);
        }

        .app-navbar-modern .dropdown-item.active,
        .app-navbar-modern .dropdown-item:active {
            color: #075bb5;
            background: rgba(10,132,255,.10);
            border-color: rgba(10,132,255,.12);
        }

        .app-navbar-modern .dropdown-divider {
            margin: .42rem .25rem;
            border-color: rgba(15,23,42,.08);
        }

        .location-switcher,
        .form-select.location-switcher {
            min-width: 168px;
            min-height: 40px;
            padding-top: .46rem;
            padding-bottom: .46rem;
            border: 1px solid rgba(15,23,42,.12) !important;
            border-radius: 13px;
            background-color: #ffffff !important;
            color: #111827 !important;
            -webkit-text-fill-color: #111827 !important;
            color-scheme: light !important;
            font-size: .88rem;
            font-weight: 650;
            box-shadow: inset 0 1px 0 rgba(255,255,255,.96);
            opacity: 1 !important;
            transition: border-color .18s ease, background .18s ease, box-shadow .18s ease;
        }

        .location-switcher option,
        .form-select.location-switcher option {
            background: #ffffff !important;
            color: #111827 !important;
            -webkit-text-fill-color: #111827 !important;
        }

        .location-switcher:hover,
        .location-switcher:focus,
        .location-switcher:focus-visible {
            border-color: rgba(10,132,255,.42) !important;
            background-color: #ffffff !important;
            color: #111827 !important;
            -webkit-text-fill-color: #111827 !important;
            box-shadow: 0 0 0 .2rem rgba(10,132,255,.09) !important;
            outline: none;
        }

        .app-user-btn {
            min-height: 40px;
            padding: .35rem .58rem .35rem .38rem;
            gap: .48rem;
            border: 1px solid rgba(15,23,42,.10);
            border-radius: 14px;
            background: rgba(248,250,252,.88);
            color: #1f2937;
            box-shadow: inset 0 1px 0 rgba(255,255,255,.9);
            transition: border-color .18s ease, background .18s ease, transform .18s ease, box-shadow .18s ease;
        }

        .app-user-btn:hover,
        .app-user-btn:focus-visible,
        .app-user-btn.show {
            color: #075bb5;
            border-color: rgba(10,132,255,.28);
            background: #fff;
            transform: translateY(-1px);
            box-shadow: 0 8px 18px rgba(15,23,42,.07);
        }

        .app-user-avatar {
            width: 29px;
            height: 29px;
            flex: 0 0 29px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            border-radius: 10px;
            background: linear-gradient(145deg, #eaf4ff, #dbeafe);
            color: #075bb5;
            font-size: .78rem;
            font-weight: 850;
            box-shadow: inset 0 0 0 1px rgba(10,132,255,.10);
        }

        .app-user-btn-label {
            max-width: 180px;
            font-size: .87rem;
        }

        .app-navbar-modern .navbar-toggler {
            width: 43px;
            height: 43px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: 0;
            border: 1px solid rgba(15,23,42,.10);
            border-radius: 14px;
            background: rgba(248,250,252,.9);
            box-shadow: inset 0 1px 0 rgba(255,255,255,.9);
            transition: background .18s ease, border-color .18s ease, transform .18s ease;
        }

        .app-navbar-modern .navbar-toggler:hover,
        .app-navbar-modern .navbar-toggler:focus-visible {
            background: #fff;
            border-color: rgba(10,132,255,.28);
            transform: translateY(-1px);
            box-shadow: 0 0 0 .2rem rgba(10,132,255,.08);
        }

        @media (min-width: 1721px) {
            .app-brand-logo {
                width: 238px;
                height: 48px;
            }
        }

        @media (min-width: 1400px) and (max-width: 1720px) {
            .app-brand-logo {
                width: 190px;
                height: 42px;
            }

            .app-navbar-modern .nav-link {
                padding-left: .54rem;
                padding-right: .54rem;
                font-size: .84rem;
            }

            .location-switcher {
                min-width: 168px;
                max-width: 190px;
                font-size: .82rem;
            }

            .app-user-btn-label {
                max-width: 135px;
                font-size: .81rem;
            }
        }

        /* Kontrastschutz: globale Seitenstyles dürfen die helle Glass-Navigation nicht umfärben. */
        .app-navbar-modern .navbar-nav > .nav-item > .nav-link {
            color: #374151 !important;
        }

        .app-navbar-modern .navbar-nav > .nav-item > .nav-link:hover,
        .app-navbar-modern .navbar-nav > .nav-item > .nav-link:focus-visible {
            color: #111827 !important;
        }

        .app-navbar-modern .navbar-nav > .nav-item > .nav-link.active {
            color: #075bb5 !important;
        }

        .app-navbar-modern .navbar-nav > .nav-item > .nav-link.nav-cta,
        .app-navbar-modern .navbar-nav > .nav-item > .nav-link.nav-cta:hover,
        .app-navbar-modern .navbar-nav > .nav-item > .nav-link.nav-cta:focus-visible,
        .app-navbar-modern .navbar-nav > .nav-item > .nav-link.nav-cta.active {
            color: #ffffff !important;
        }

        .app-navbar-modern .dropdown-menu {
            color: #111827 !important;
        }

        .app-navbar-modern .dropdown-item {
            color: #334155 !important;
        }

        .app-navbar-modern .dropdown-item:hover,
        .app-navbar-modern .dropdown-item:focus {
            color: #0f172a !important;
        }

        .app-navbar-modern .dropdown-item.active,
        .app-navbar-modern .dropdown-item:active {
            color: #075bb5 !important;
        }

        .app-navbar-modern .app-user-btn {
            color: #1f2937 !important;
        }

        .app-navbar-modern .location-switcher-form,
        .app-navbar-modern select.location-switcher {
            color-scheme: light !important;
        }

        .app-navbar-modern select.location-switcher {
            background-color: #ffffff !important;
            color: #111827 !important;
            -webkit-text-fill-color: #111827 !important;
            opacity: 1 !important;
        }

        .app-navbar-modern select.location-switcher option {
            background-color: #ffffff !important;
            color: #111827 !important;
        }

        .app-navbar-modern .nav-action-badge {
            color: #ffffff !important;
        }

        .app-navbar-modern .navbar-toggler-icon {
            opacity: .82;
        }

        @media (min-width: 1025px) {
            .app-navbar-modern .navbar-toggler {
                display: none !important;
            }
        }

        /* Typische Desktop-/Laptopbreiten (1200–1399 px): kein Hamburger, bewusst kompakt. */
        @media (min-width: 1200px) and (max-width: 1399.98px) {
            .navbar.app-navbar-modern {
                padding: .48rem .55rem .14rem;
            }

            .app-navbar-modern > .container-fluid {
                min-height: 58px;
                padding: .36rem .44rem;
                gap: .22rem;
                border-radius: 19px;
                flex-wrap: nowrap;
            }

            .app-brand {
                margin-right: .08rem;
            }

            .app-brand-logo {
                width: 152px;
                height: 36px;
                object-fit: contain;
            }

            .app-navbar-modern .navbar-collapse {
                min-width: 0;
            }

            .app-navbar-modern .navbar-nav {
                min-width: 0;
                gap: .04rem;
            }

            .app-navbar-modern .nav-link {
                min-height: 38px;
                padding: .48rem .36rem;
                border-radius: 11px;
                font-size: .775rem;
                white-space: nowrap;
            }

            .app-navbar-modern .nav-link.active::after {
                bottom: 3px;
                width: 4px;
                height: 4px;
            }

            .nav-action-badge {
                min-width: 17px;
                height: 17px;
                padding: 0 .27rem;
                font-size: .57rem;
                right: -.26rem;
            }

            .location-switcher-form {
                margin-right: .28rem !important;
                margin-left: .22rem;
            }

            .location-switcher {
                min-width: 155px;
                max-width: 175px;
                min-height: 38px;
                padding-left: .48rem;
                padding-right: 1.7rem;
                font-size: .74rem;
                border-radius: 11px;
            }

            .app-user-btn {
                min-height: 38px;
                padding: .28rem .42rem .28rem .3rem;
                gap: .34rem;
                border-radius: 11px;
                white-space: nowrap;
            }

            .app-user-avatar {
                width: 26px;
                height: 26px;
                flex-basis: 26px;
                border-radius: 8px;
                font-size: .7rem;
            }

            .app-user-btn-label {
                max-width: 94px;
                overflow: hidden;
                text-overflow: ellipsis;
                white-space: nowrap;
                font-size: .73rem;
            }

            .app-navbar-modern .dropdown-menu {
                font-size: .84rem;
            }
        }

        /* Kompakter Desktop ab 1025 px. Bis einschließlich 1024 px bleibt bewusst die Smartphone-/Hamburger-Navigation aktiv. */
        @media (min-width: 1025px) and (max-width: 1199.98px) {
            .navbar.app-navbar-modern {
                padding: .42rem .5rem .12rem;
            }

            .app-navbar-modern > .container-fluid {
                min-height: 0;
                padding: .4rem .46rem;
                gap: .32rem;
                border-radius: 19px;
                flex-wrap: wrap;
                align-items: center;
            }

            .app-brand {
                margin-right: auto;
            }

            .app-brand-logo {
                width: clamp(150px, 20vw, 184px);
                height: 38px;
                object-fit: contain;
            }

            .app-navbar-modern .navbar-toggler {
                display: none !important;
            }

            .app-navbar-modern .navbar-collapse,
            .app-navbar-modern .navbar-collapse.collapse,
            .app-navbar-modern .navbar-collapse.collapsing {
                display: flex !important;
                flex: 0 0 100%;
                flex-basis: 100% !important;
                width: 100%;
                min-width: 0;
                height: auto !important;
                margin-top: .18rem;
                padding: .42rem;
                gap: .42rem;
                flex-wrap: wrap;
                align-items: center;
                border: 1px solid rgba(15,23,42,.065);
                border-radius: 15px;
                background: rgba(248,250,252,.70);
                box-shadow: inset 0 1px 0 rgba(255,255,255,.88);
                visibility: visible !important;
            }

            .app-navbar-modern .navbar-nav {
                width: 100%;
                min-width: 0;
                margin: 0 !important;
                padding: 0;
                gap: .24rem;
            }

            .app-navbar-modern .nav-link {
                min-height: 38px;
                padding: .46rem .54rem;
                border-radius: 11px;
                font-size: .78rem;
                white-space: nowrap;
            }

            .app-navbar-modern .nav-link.active::after {
                bottom: 3px;
                width: 4px;
                height: 4px;
            }

            .nav-action-badge {
                min-width: 17px;
                height: 17px;
                padding: 0 .27rem;
                font-size: .57rem;
            }

            .location-switcher-form {
                flex: 1 1 300px;
                max-width: 430px;
                margin: 0 !important;
            }

            .location-switcher,
            .form-select.location-switcher {
                width: 100%;
                min-width: 0;
                max-width: none;
                min-height: 40px;
                padding-left: .58rem;
                padding-right: 2rem;
                font-size: .79rem;
                border-radius: 11px;
            }

            .app-navbar-modern .navbar-collapse > .dropdown {
                flex: 1 1 250px;
                max-width: 360px;
                margin: 0 0 0 auto;
            }

            .app-user-btn {
                width: 100%;
                min-height: 40px;
                padding: .3rem .48rem .3rem .32rem;
                gap: .38rem;
                border-radius: 11px;
                white-space: nowrap;
            }

            .app-user-avatar {
                width: 27px;
                height: 27px;
                flex-basis: 27px;
                border-radius: 8px;
                font-size: .72rem;
            }

            .app-user-btn-label {
                max-width: none;
                overflow: hidden;
                text-overflow: ellipsis;
                white-space: nowrap;
                font-size: .77rem;
            }
        }

        @media (min-width: 1025px) and (max-width: 1199.98px) {
            .app-navbar-modern .navbar-nav {
                display: flex !important;
                flex-direction: row;
                flex-wrap: wrap;
                justify-content: center;
            }

            .app-navbar-modern .navbar-nav > .nav-item {
                flex: 0 0 auto;
            }
        }


        /* Smartphone-Layout inklusive iPad/Tablet bis einschließlich 1024 px. */
        @media (max-width: 1024px) {
            .navbar.app-navbar-modern {
                padding: .45rem .55rem .12rem;
            }

            .app-navbar-modern > .container-fluid {
                padding: .42rem .48rem;
                border-radius: 20px;
                flex-wrap: wrap;
            }

            .app-brand-logo {
                width: 216px;
                height: 44px;
            }

            .app-navbar-modern .navbar-toggler {
                display: inline-flex !important;
            }

            .app-navbar-modern .navbar-collapse {
                width: 100%;
                margin-top: .45rem;
                padding: .62rem;
                border: 1px solid rgba(15,23,42,.07);
                border-radius: 16px;
                background: rgba(248,250,252,.76);
                box-shadow: inset 0 1px 0 rgba(255,255,255,.86);
                backdrop-filter: blur(18px);
                -webkit-backdrop-filter: blur(18px);
            }

            .app-navbar-modern .navbar-nav {
                gap: .36rem;
            }

            .app-navbar-modern .nav-link {
                justify-content: space-between;
                min-height: 46px;
                padding: .72rem .82rem;
                border-radius: 13px;
                background: rgba(255,255,255,.82);
                border-color: rgba(15,23,42,.055);
            }

            .app-navbar-modern .nav-link.active::after {
                left: 11px;
                bottom: 50%;
                transform: translateY(50%);
            }

            .app-navbar-modern .nav-link.active {
                padding-left: 1.35rem;
            }

            .app-navbar-modern .nav-link.nav-cta {
                justify-content: center;
                padding-left: .82rem;
            }

            .app-navbar-modern .dropdown-menu {
                width: 100%;
                margin: .35rem 0 0 !important;
                padding: .38rem;
                border-radius: 13px;
                box-shadow: none;
                background: rgba(255,255,255,.96);
            }

            .location-switcher-form,
            .app-navbar-modern .dropdown {
                width: 100%;
                margin-top: .45rem;
            }

            .location-switcher,
            .app-user-btn {
                width: 100%;
                min-height: 46px;
                border-radius: 13px;
            }

            .app-user-btn {
                justify-content: flex-start;
            }

            .app-user-btn::after {
                margin-left: auto;
            }

            .app-user-btn-label {
                max-width: none;
            }

            .nav-action-badge {
                position: static;
                transform: none;
                margin-left: .45rem;
                border-width: 1px;
            }
        }

        @media (max-width: 575.98px) {
            .navbar.app-navbar-modern {
                padding-left: .45rem;
                padding-right: .45rem;
            }

            .app-navbar-modern > .container-fluid {
                border-radius: 18px;
                padding: .35rem .4rem;
            }

            .app-brand {
                max-width: calc(100vw - 94px);
            }

            .app-brand-logo {
                width: 205px;
                height: 42px;
                max-width: calc(100vw - 105px);
            }

            .app-navbar-modern .navbar-collapse {
                max-height: calc(100dvh - 86px);
                overflow-y: auto;
                overscroll-behavior: contain;
                scrollbar-width: thin;
            }
        }

        @media (max-width: 360px) {
            .app-brand-logo {
                display: none;
            }

            .app-brand-fallback {
                display: inline-block;
                padding-left: .25rem;
            }
        }

        @media (prefers-reduced-motion: reduce) {
            .navbar.app-navbar-modern,
            .app-navbar-modern > .container-fluid,
            .app-navbar-modern .nav-link,
            .app-brand,
            .app-user-btn,
            .app-navbar-modern .dropdown-item,
            .app-navbar-modern .navbar-toggler {
                transition: none !important;
                transform: none !important;
            }
        }
    </style>
</head>
<body>
<nav class="navbar navbar-expand-xl navbar-light app-navbar-modern sticky-top">
    <div class="container-fluid">
        <a class="navbar-brand app-brand" href="dashboard.php" aria-label="Reklamation8D Dashboard">
            <img
                src="assets/logo-reklamation8d-light.png?v=60"
                alt="Reklamation8D"
                class="app-brand-logo"
                onerror="this.style.display='none'; this.nextElementSibling.style.display='inline-block';"
            >
            <span class="app-brand-fallback">
                Reklamation8D
                <span class="app-brand-sub">8D Tool</span>
            </span>
        </a>

        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#mainNav" aria-controls="mainNav" aria-expanded="false" aria-label="Navigation öffnen">
            <span class="navbar-toggler-icon"></span>
        </button>

        <div class="collapse navbar-collapse" id="mainNav">
            <?php if ($user): ?>
                <ul class="navbar-nav me-auto mb-2 mb-xl-0">
                    <li class="nav-item"><a class="nav-link<?= nav_active('dashboard.php', $currentPage) ?>" href="dashboard.php">Dashboard</a></li>
                    <li class="nav-item"><a class="nav-link<?= nav_active('claims.php', $currentPage) ?>" href="claims.php">Reklamationen</a></li>
                    <?php if (can_edit()): ?>
                        <li class="nav-item"><a class="nav-link<?= nav_active('close_reviews.php', $currentPage) ?>" href="close_reviews.php">Freigaben</a></li>
                    <?php endif; ?>
                    <?php if (can_view_analytics_nav($user)): ?>
                        <li class="nav-item"><a class="nav-link<?= nav_active('auswertungen.php', $currentPage) ?>" href="auswertungen.php">Auswertung</a></li>
                    <?php endif; ?>

                    <li class="nav-item">
                        <a class="nav-link position-relative<?= nav_active('my_actions.php', $currentPage) ?>" href="my_actions.php">
                            Meine Maßnahmen
                            <?php if ($myOpenActionsCount > 0): ?>
                                <span class="nav-action-badge badge rounded-pill <?= $myCriticalActionsCount > 0 ? 'bg-danger' : 'bg-primary' ?>" title="<?= (int)$myOpenActionsCount ?> ungelesene offene Maßnahme<?= $myOpenActionsCount === 1 ? '' : 'n' ?>">
                                    <?= e(nav_count_label((int)$myOpenActionsCount)) ?>
                                </span>
                            <?php endif; ?>
                        </a>
                    </li>

                    <?php if (can_edit()): ?>
                        <li class="nav-item<?= $myOpenActionsCount > 0 ? ' ms-xl-2' : '' ?>">
                            <a class="nav-link nav-cta<?= nav_active('claim_create.php', $currentPage) ?>" href="claim_create.php">+ Neue Reklamation</a>
                        </li>
                    <?php endif; ?>

                    <li class="nav-item feedback-nav-item ms-xl-1">
                        <button type="button" class="nav-link feedback-nav-btn" data-bs-toggle="modal" data-bs-target="#globalFeedbackModal" aria-label="Feedback geben">
                            <span class="feedback-nav-icon" aria-hidden="true">
                                <svg viewBox="0 0 24 24"><path d="M21 12a8.5 8.5 0 0 1-9 8.48 9.8 9.8 0 0 1-3.7-.93L3 21l1.45-4.35A8.5 8.5 0 1 1 21 12Z"/><path d="M8.5 12h.01M12 12h.01M15.5 12h.01"/></svg>
                            </span>
                            <span>Feedback</span>
                        </button>
                    </li>

                    <?php if (is_admin()): ?>
                        <li class="nav-item dropdown">
                            <a class="nav-link dropdown-toggle<?= nav_active_any($adminPages, $currentPage) ?>" href="#" role="button" data-bs-toggle="dropdown" aria-expanded="false">
                                Administration
                            </a>
                            <ul class="dropdown-menu">
                                <li><a class="dropdown-item<?= nav_active_any(['users.php', 'user_form.php'], $currentPage) ?>" href="users.php">Benutzer</a></li>
                                <li><a class="dropdown-item<?= nav_active('locations.php', $currentPage) ?>" href="locations.php">Standorte</a></li>
                                <li><a class="dropdown-item<?= nav_active('8d_catalog_admin.php', $currentPage) ?>" href="8d_catalog_admin.php">Standorte &amp; Fehlerkataloge</a></li>
                                <li><a class="dropdown-item<?= nav_active('close_review_admin.php', $currentPage) ?>" href="close_review_admin.php">Abschlussfreigabe je Standort</a></li>
                                <li><a class="dropdown-item<?= nav_active('partner_catalog_admin.php', $currentPage) ?>" href="partner_catalog_admin.php">Partner-Stammdaten</a></li>
                                <li><a class="dropdown-item<?= nav_active_any(['groups.php', 'group_form.php', 'group_save.php', 'group_delete.php'], $currentPage) ?>" href="groups.php">Gruppen</a></li>
                                <li><a class="dropdown-item<?= nav_active('action_escalation_run.php', $currentPage) ?>" href="action_escalation_run.php">Ampel-Eskalation</a></li>
                                <li><a class="dropdown-item<?= nav_active('audit_log.php', $currentPage) ?>" href="audit_log.php">Änderungsprotokoll</a></li>
                                <li>
                                    <a class="dropdown-item<?= nav_active('feedback_admin.php', $currentPage) ?> d-flex align-items-center" href="feedback_admin.php">
                                        <span>Feedback</span>
                                        <?php if ($feedbackOpenCount > 0): ?><span class="feedback-admin-badge"><?= e(nav_count_label($feedbackOpenCount)) ?></span><?php endif; ?>
                                    </a>
                                </li>
                                <li><hr class="dropdown-divider"></li>
                                <li><a class="dropdown-item<?= nav_active('step_templates.php', $currentPage) ?>" href="step_templates.php">8D-Vorlagen</a></li>
                                <li><a class="dropdown-item<?= nav_active('step_template_compare.php', $currentPage) ?>" href="step_template_compare.php">Versionen vergleichen</a></li>
                            </ul>
                        </li>
                    <?php endif; ?>
                </ul>

                <?php if ($user && user_has_global_claim_access($user) && $locationsEnabled && $allowedLocations): ?>
                    <form method="post" action="set_location.php" class="d-flex align-items-center me-xl-3 mb-2 mb-xl-0 location-switcher-form">
                        <?= csrf_field() ?>
                        <select name="standort_id" class="form-select form-select-sm location-switcher" onchange="this.form.submit()" aria-label="Standort wählen">
                            <option value="all" <?= $selectedLocationId === null ? 'selected' : '' ?>>Alle Standorte</option>
                            <?php foreach ($allowedLocations as $loc): ?>
                                <option value="<?= (int)$loc['id'] ?>" <?= $selectedLocationId === (int)$loc['id'] ? 'selected' : '' ?>><?= e($loc['kuerzel']) ?> · <?= e($loc['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </form>
                <?php elseif (is_admin() && $locationsEnabled): ?>
                    <a href="run_location_migration.php" class="btn btn-sm btn-warning me-xl-3 mb-2 mb-md-0">Standorte zuweisen</a>
                <?php endif; ?>

                <div class="dropdown">
                    <button class="btn btn-sm dropdown-toggle app-user-btn" type="button" data-bs-toggle="dropdown" title="<?= e($user['name']) ?> · <?= e(role_label($user['role'])) ?>">
                        <span class="app-user-avatar" aria-hidden="true"><?= e($navUserInitial !== '' ? $navUserInitial : 'U') ?></span>
                        <span class="app-user-btn-label"><?= e($user['name']) ?> · <?= e(role_label($user['role'])) ?></span>
                    </button>
                    <ul class="dropdown-menu dropdown-menu-end">
                        <li><a class="dropdown-item" href="profile.php">Mein Profil</a></li>
                        <li><hr class="dropdown-divider"></li>
                        <li><a class="dropdown-item" href="logout.php">Logout</a></li>
                    </ul>
                </div>
            <?php endif; ?>
        </div>
    </div>
</nav>

<?php if ($user): ?>
<div class="modal fade feedback-modal" id="globalFeedbackModal" tabindex="-1" aria-labelledby="globalFeedbackModalTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <div class="feedback-modal-head">
                <div class="feedback-modal-title-row">
                    <span class="feedback-modal-mark" aria-hidden="true">
                        <svg viewBox="0 0 24 24"><path d="M21 12a8.5 8.5 0 0 1-9 8.48 9.8 9.8 0 0 1-3.7-.93L3 21l1.45-4.35A8.5 8.5 0 1 1 21 12Z"/><path d="M8.5 12h.01M12 12h.01M15.5 12h.01"/></svg>
                    </span>
                    <div>
                        <h2 id="globalFeedbackModalTitle">Feedback geben</h2>
                        <p>Was können wir auf dieser Seite besser machen?</p>
                    </div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Schließen"></button>
            </div>

            <div class="modal-body feedback-modal-body">
                <div class="feedback-context">
                    <span class="feedback-context-dot" aria-hidden="true"></span>
                    <div><strong>Betroffene Seite wird automatisch mitgesendet.</strong><br><span data-feedback-context-page><?= e($currentPage) ?></span></div>
                </div>

                <form id="globalFeedbackForm" action="feedback_store.php" method="post" enctype="multipart/form-data">
                    <?= csrf_field() ?>
                    <input type="hidden" name="page_path" value="<?= e($currentPage) ?>">
                    <input type="hidden" name="page_url" value="">
                    <input type="hidden" name="page_title" value="<?= e(APP_NAME) ?>">
                    <input type="hidden" name="viewport" value="">
                    <input type="hidden" name="return_url" value="<?= e($currentPage ?: 'dashboard.php') ?>">

                    <div class="mb-3">
                        <label class="form-label">Was für ein Feedback ist es?</label>
                        <div class="feedback-type-grid">
                            <div class="feedback-type-option"><input id="fbTypeImprove" type="radio" name="feedback_type" value="improvement" checked><label for="fbTypeImprove">Verbesserung</label></div>
                            <div class="feedback-type-option"><input id="fbTypeWish" type="radio" name="feedback_type" value="wish"><label for="fbTypeWish">Wunsch / Idee</label></div>
                            <div class="feedback-type-option"><input id="fbTypeBug" type="radio" name="feedback_type" value="bug"><label for="fbTypeBug">Fehler / Problem</label></div>
                            <div class="feedback-type-option"><input id="fbTypeUsability" type="radio" name="feedback_type" value="usability"><label for="fbTypeUsability">Bedienung</label></div>
                            <div class="feedback-type-option"><input id="fbTypePraise" type="radio" name="feedback_type" value="praise"><label for="fbTypePraise">Lob / Allgemein</label></div>
                        </div>
                    </div>

                    <div class="row g-3">
                        <div class="col-md-8">
                            <label class="form-label" for="feedbackSubject">Bereich / kurze Überschrift</label>
                            <input class="form-control" id="feedbackSubject" name="subject" maxlength="255" placeholder="z. B. Maßnahmenansicht auf dem Dashboard">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Wie zufrieden bist du?</label>
                            <div class="feedback-rating-row" aria-label="Bewertung von 1 bis 5">
                                <?php for ($i = 1; $i <= 5; $i++): ?>
                                    <span class="feedback-star"><input id="feedbackRating<?= $i ?>" type="radio" name="rating" value="<?= $i ?>"><label for="feedbackRating<?= $i ?>" title="<?= $i ?> von 5">★</label></span>
                                <?php endfor; ?>
                            </div>
                        </div>
                    </div>

                    <div class="mt-3">
                        <label class="form-label" for="feedbackMessage">Dein Feedback *</label>
                        <textarea class="form-control" id="feedbackMessage" name="message" required maxlength="10000" placeholder="Was ist dir aufgefallen? Was funktioniert nicht gut oder ist unübersichtlich?"></textarea>
                    </div>

                    <div class="mt-3">
                        <label class="form-label" for="feedbackDesiredChange">Wie würdest du es verbessern? <span class="text-muted fw-normal">(optional)</span></label>
                        <textarea class="form-control" id="feedbackDesiredChange" name="desired_change" maxlength="10000" placeholder="Beschreibe deinen Wunsch oder wie es deiner Meinung nach besser funktionieren sollte."></textarea>
                    </div>

                    <div class="feedback-upload mt-3" data-feedback-upload>
                        <div class="feedback-upload-top">
                            <div class="feedback-upload-copy"><strong>Screenshots anhängen</strong>Bis zu 4 Bilder · JPG, PNG, WEBP oder GIF · max. 8 MB je Bild</div>
                            <input class="form-control form-control-sm" type="file" name="screenshots[]" accept="image/jpeg,image/png,image/webp,image/gif" multiple>
                        </div>
                        <div class="feedback-preview" data-feedback-preview></div>
                    </div>

                    <div class="feedback-result" data-feedback-result role="status" aria-live="polite"></div>

                    <div class="feedback-modal-footer">
                        <div class="feedback-privacy-note">Nutzer, aktuelle Seite und technische Bildschirmgröße werden zur besseren Zuordnung mitgespeichert. Screenshots sind nur für Administratoren sichtbar.</div>
                        <button class="feedback-submit" type="submit" data-feedback-submit>Feedback senden</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>

<main class="container-fluid py-4">
    <?php render_flash(); ?>
