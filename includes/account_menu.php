<details class="account-menu">
    <summary>Account</summary>
    <div class="account-menu-panel">
        <a href="account.php"<?= basename($_SERVER['SCRIPT_NAME'] ?? '') === 'account.php' ? ' aria-current="page"' : '' ?>>Account details</a>
        <a href="update.php">Change password</a>
        <form action="logout.php" method="post">
            <?= csrf_field() ?>
            <button type="submit" name="logout" value="1">Sign out</button>
        </form>
    </div>
</details>
<script src="account-menu.js" defer></script>
