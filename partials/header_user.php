
<?php
/*
|--------------------------------------------------------------------------
| 1. SESSION
|--------------------------------------------------------------------------
*/

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

/*
|--------------------------------------------------------------------------
| 2. HALAMAN AKTIF
|--------------------------------------------------------------------------
*/

$current = basename($_SERVER['PHP_SELF'] ?? '');

/*
|--------------------------------------------------------------------------
| 3. DATA USER
|--------------------------------------------------------------------------
*/

$userName = $_SESSION['name']
    ?? $_SESSION['nama']
    ?? 'User';

$userName = htmlspecialchars(
    (string) $userName,
    ENT_QUOTES,
    'UTF-8'
);

$userInitial = strtoupper(
    substr((string) ($_SESSION['name'] ?? $_SESSION['nama'] ?? 'U'), 0, 1)
);

/*
|--------------------------------------------------------------------------
| 4. MENU USER
|--------------------------------------------------------------------------
*/

$menus = [
    ['dashboard.php', '▦', 'Dashboard'],
    ['transaksi.php', '＋', 'Tambah Transaksi'],
    ['daftar_transaksi.php', '⇄', 'Daftar Transaksi'],
    ['laporan.php', '▤', 'Laporan'],
    ['pengaturan_user.php', '⚙', 'Pengaturan'],
];

/*
|--------------------------------------------------------------------------
| 5. JUDUL HALAMAN
|--------------------------------------------------------------------------
*/

$pageTitle = ucwords(
    str_replace(
        ['.php', '_'],
        ['', ' '],
        $current
    )
);

$pageTitle = htmlspecialchars(
    $pageTitle,
    ENT_QUOTES,
    'UTF-8'
);
?>

<!-- =====================================================
     USER SIDEBAR
====================================================== -->

<aside class="admin-sidebar user-sidebar">

    <!-- BRAND -->

    <a class="sidebar-brand" href="dashboard.php">

        <span>
            <strong>SISTEM</strong>
            <small>KEUANGAN</small>
        </span>

    </a>


    <!-- MENU LABEL -->

    <div class="sidebar-label">
        MENU UTAMA
    </div>


    <!-- NAVIGATION -->

    <nav class="sidebar-menu">

        <?php foreach ($menus as $menu): ?>

            <a
                class="sidebar-link <?= $current === $menu[0] ? 'active' : ''; ?>"
                href="<?= htmlspecialchars($menu[0], ENT_QUOTES, 'UTF-8'); ?>"
                <?= $current === $menu[0] ? 'aria-current="page"' : ''; ?>
            >

                <span class="sidebar-icon">
                    <?= htmlspecialchars($menu[1], ENT_QUOTES, 'UTF-8'); ?>
                </span>

                <span>
                    <?= htmlspecialchars($menu[2], ENT_QUOTES, 'UTF-8'); ?>
                </span>

            </a>

        <?php endforeach; ?>

    </nav>


    <!-- SIDEBAR BOTTOM -->

    <div class="sidebar-bottom">

        <!-- USER PROFILE -->

        <div class="admin-profile">

            <div class="avatar-gold">
                <?= htmlspecialchars($userInitial, ENT_QUOTES, 'UTF-8'); ?>
            </div>

            <div class="user-profile-info">

                <strong>
                    <?= $userName; ?>
                </strong>

                <small>
                    USER
                </small>

            </div>

        </div>


        <!-- LOGOUT -->

        <a
            class="logout-link"
            href="../auth/logout.php"
            onclick="return confirm('Yakin ingin logout?')"
        >

            ↪ <span>Logout</span>

        </a>

    </div>

</aside>


<!-- =====================================================
     USER TOPBAR
====================================================== -->

<div class="admin-topbar">

    <span class="topbar-caption">

        OVERVIEW /

        <strong>
            <?= $pageTitle; ?>
        </strong>

    </span>


    <span class="topbar-status">

        <i></i>

        Sistem aktif

    </span>

</div>


<!-- =====================================================
     USER STYLE
     Mengikuti struktur CSS admin.css
====================================================== -->

<style>

    /* =====================================
       USER SIDEBAR
    ===================================== */

    .user-sidebar {
        background: #111111;
    }

    .user-sidebar .sidebar-brand {
        text-decoration: none;
    }

    .user-sidebar .sidebar-link {
        text-decoration: none;
    }

    .user-sidebar .sidebar-link.active {
        color: #d6ae49;
    }

    .user-sidebar .sidebar-icon {
        display: inline-flex;
        align-items: center;
        justify-content: center;
    }

    /* =====================================
       USER PROFILE
    ===================================== */

    .user-sidebar .user-profile-info {
        min-width: 0;
        overflow: hidden;
    }

    .user-sidebar .user-profile-info strong {
        display: block;
        color: #ffffff;
        font-size: 12px;
        max-width: 150px;
        overflow-wrap: anywhere;
    }

    .user-sidebar .user-profile-info small {
        display: block;
        color: #d6ae49;
        font-size: 10px;
        letter-spacing: 1px;
        margin-top: 3px;
    }

    /* =====================================
       USER TOPBAR
    ===================================== */

    .admin-topbar {
        display: flex;
        align-items: center;
        justify-content: space-between;
    }

    .topbar-caption {
        font-size: 12px;
        color: #888888;
    }

    .topbar-caption strong {
        color: #222222;
    }

    .topbar-status {
        display: flex;
        align-items: center;
        gap: 7px;
        font-size: 11px;
        color: #777777;
    }

    .topbar-status i {
        width: 7px;
        height: 7px;
        display: inline-block;
        background: #38a169;
        border-radius: 50%;
    }

</style>
