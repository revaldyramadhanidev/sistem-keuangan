
<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$current = basename($_SERVER['PHP_SELF']);

$menus = [
    ['dashboard.php', '▦', 'Dashboard'],
    ['users.php', '♙', 'Manajemen User'],
    ['transaksi.php', '⇄', 'Data Transaksi'],
    ['categories.php', '◇', 'Kategori'],
    ['laporan.php', '▤', 'Laporan'],
    ['pengaturan_admin.php', '⚙', 'Pengaturan'],
];
?>

<aside class="admin-sidebar">

    <a class="sidebar-brand" href="dashboard.php">
        <span>
            <strong>SISTEM</strong>
            <small>KEUANGAN</small>
        </span>
    </a>

    <div class="sidebar-label">MENU UTAMA</div>

    <nav class="sidebar-menu">
        <?php foreach ($menus as $menu): ?>
            <a
                class="sidebar-link <?= $current === $menu[0] ? 'active' : ''; ?>"
                href="<?= htmlspecialchars($menu[0]); ?>"
            >
                <span class="sidebar-icon">
                    <?= $menu[1]; ?>
                </span>

                <span>
                    <?= htmlspecialchars($menu[2]); ?>
                </span>
            </a>
        <?php endforeach; ?>
    </nav>

    <div class="sidebar-bottom">

        <div class="admin-profile">

            <div class="avatar-gold">
                <?= strtoupper(substr($_SESSION['name'] ?? 'A', 0, 1)); ?>
            </div>

            <div>
                <strong>
                    <?= htmlspecialchars($_SESSION['name'] ?? 'Admin'); ?>
                </strong>

                <small>ADMINISTRATOR</small>
            </div>

        </div>

        <a
            class="logout-link"
            href="../auth/logout.php"
            onclick="return confirm('Yakin ingin logout?')"
        >
            ↪ <span>Logout</span>
        </a>

    </div>

</aside>

<div class="admin-topbar">

    <span class="topbar-caption">
        OVERVIEW / <strong>
            <?= htmlspecialchars(
                ucwords(str_replace(
                    ['.php', '_'],
                    ['', ' '],
                    $current
                ))
            ); ?>
        </strong>
    </span>

    <span class="topbar-status">
        <i></i> Sistem aktif
    </span>

</div>
