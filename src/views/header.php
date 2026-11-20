<?php
global $USER;
?>
<header class="site-header">
    <nav class="site-header__nav" aria-label="Основная навигация">
        <a href="/albums.php">Альбомы</a>
        <a href="/photos.php">Фотографии</a>
    </nav>
    <div class="site-header__account">
        <a href="/personal.php"><?= htmlspecialchars($USER->callsign, ENT_QUOTES, 'UTF-8') ?></a>
        <form class="site-header__logout" action="/logout.php" method="post">
            <button type="submit">Выйти</button>
        </form>
    </div>
</header>
