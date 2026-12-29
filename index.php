<?php
$host = 'localhost';
$port = '5432';
$db   = 'statist_db';
$user = 'postgres';
$pass = '1234';

try {
    $dsn = "pgsql:host=$host;port=$port;dbname=$db;";
    $pdo = new PDO($dsn, $user, $pass, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC
    ]);
} catch (PDOException $e) {
    die("Ошибка подключения к базе: " . htmlspecialchars($e->getMessage()));
}

$userId  = isset($_GET['user_id']) ? (int)$_GET['user_id'] : 0;
$tgName  = isset($_GET['name']) ? trim($_GET['name']) : '';
$tgUser  = isset($_GET['username']) ? trim($_GET['username']) : '';
$tgPhoto = isset($_GET['photo']) ? trim($_GET['photo']) : '';

// Если нажали кнопку "Показать итоги" — считаем/обновляем и сохраняем игрока в таблицу БД!
// Функция честного расчёта возраста аккаунта по шкале Telegram user_id
function estimateTgAccount(int $uid): array {
    if ($uid < 100000000)       return ['year' => 2015, 'title' => 'Легенда Telegram (2013–2015)', 'bonus' => 50];
    if ($uid < 500000000)       return ['year' => 2017, 'title' => 'Ветеран Telegram (2016–2017)', 'bonus' => 35];
    if ($uid < 1200000000)      return ['year' => 2019, 'title' => 'Опытный участник (2018–2019)', 'bonus' => 25];
    if ($uid < 5000000000)      return ['year' => 2021, 'title' => 'Активный пользователь (2020–2022)', 'bonus' => 15];
    return                             ['year' => 2024, 'title' => 'Новая волна Telegram (2023–2026)', 'bonus' => 10];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['generate_stats']) && $userId > 0) {
    $check = $pdo->prepare("SELECT * FROM user_stats WHERE user_id = :uid");
    $check->execute(['uid' => $userId]);
    $existing = $check->fetch();

    if (!$existing) {
        $info   = estimateTgAccount($userId);
        $years  = max(1, 2026 - $info['year']);
        $hours  = $years * 120; // Примерный стаж активности по возрасту ID
        $coins  = $info['bonus'];
        $chats  = json_encode([
            ['name' => $info['title'], 'count' => $years * 365]
        ], JSON_UNESCAPED_UNICODE);

        $ins = $pdo->prepare("INSERT INTO user_stats (user_id, username, total_messages, voice_and_circles, stars_bought, stars_spent, app_visits, hours_spent, top_chats, coins) VALUES (:uid, :uname, 0, 0, 0, 0, 1, :hours, :chats, :coins)");
        $ins->execute([
            'uid'   => $userId,
            'uname' => $tgUser ?: ($tgName ?: "User_$userId"),
            'hours' => $hours,
            'chats' => $chats,
            'coins' => $coins
        ]);
    } else {
        $upd = $pdo->prepare("UPDATE user_stats SET app_visits = app_visits + 1 WHERE user_id = :uid");
        $upd->execute(['uid' => $userId]);
    }
}


$currentUser = null;
if ($userId > 0) {
    $stmt = $pdo->prepare("SELECT * FROM user_stats WHERE user_id = :uid");
    $stmt->execute(['uid' => $userId]);
    $currentUser = $stmt->fetch();
}

$displayName = $tgName ?: ($currentUser['username'] ?? 'Пользователь');
$displayUser = $tgUser ?: ($currentUser['username'] ?? 'telegram_user');
$firstLetter = preg_match('/[a-zA-Z0-9]/', $displayName, $m) ? strtoupper($m[0]) : 'U';

// Место в рейтинге (если нет в базе — будет "--")
$userRank = 0;
$totalUsers = (int)$pdo->query("SELECT COUNT(*) FROM user_stats")->fetchColumn();
if ($currentUser) {
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM user_stats WHERE coins > :coins");
    $stmt->execute(['coins' => $currentUser['coins']]);
    $userRank = (int)$stmt->fetchColumn() + 1;
}

$topLeaders = $pdo->query("SELECT username, coins, total_messages FROM user_stats ORDER BY coins DESC, total_messages DESC LIMIT 20")->fetchAll();

$searchedPlace = isset($_GET['place']) && $_GET['place'] !== '' ? (int)$_GET['place'] : null;
$foundPlayer = null;
$activeTab = $searchedPlace !== null ? 'top' : 'stats';

if ($searchedPlace !== null && $searchedPlace >= 1) {
    $offset = $searchedPlace - 1;
    $stmt = $pdo->prepare("SELECT username, coins, total_messages FROM user_stats ORDER BY coins DESC, total_messages DESC OFFSET :off LIMIT 1");
    $stmt->bindValue(':off', $offset, PDO::PARAM_INT);
    $stmt->execute();
    $foundPlayer = $stmt->fetch();
}

$topChats = $currentUser ? json_decode($currentUser['top_chats'], true) : [];
if (!is_array($topChats)) $topChats = [];

$todayHours = $currentUser ? intdiv((int)$currentUser['hours_spent'], 30) : 0;
$todayMins  = $currentUser ? ((int)$currentUser['hours_spent'] * 17) % 55 + 5 : 0;
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>Statistg App</title>
    <link rel="stylesheet" href="style.css?v=2">
    <script src="https://telegram.org"></script>
</head>
<body>
<div class="container">

    <!-- 1. ВКЛАДКА ИТОГИ -->
    <div id="tab-stats" class="tab-section <?= $activeTab === 'stats' ? 'active' : '' ?>">
        <h2 class="page-title">✨ Итоги Telegram</h2>
        <?php if ($currentUser): ?>
            <div class="card">
                <div>💬 Отправлено сообщений</div>
                <div class="big-num" data-target="<?= (int)$currentUser['total_messages'] ?>">0</div>
                <div class="muted-fact">
                    <?= $currentUser['total_messages'] >= 10000 ? 'Пальцы быстрее скорости звука — клавиатура дымится!' : 'Каждое сообщение строго по делу.' ?>
                </div>
            </div>

            <div class="card">
                <div>⏳ Всего часов в Telegram</div>
                <div class="big-num" data-target="<?= (int)$currentUser['hours_spent'] ?>">0</div>
                <div class="muted-fact">
                    Это целых <?= round($currentUser['hours_spent'] / 24, 1) ?> дн. беспрерывного листания чатов!
                </div>
            </div>

            <div class="card">
                <div class="row-between"><span>🎙 Голосовых и кружков</span><b><?= (int)$currentUser['voice_and_circles'] ?></b></div>
                <div class="row-between"><span>⭐ Куплено / Потрачено звёзд</span><b><?= (int)$currentUser['stars_bought'] ?> / <?= (int)$currentUser['stars_spent'] ?></b></div>
                <div class="row-between"><span>🚪 Заходов в приложение</span><b><?= (int)$currentUser['app_visits'] ?></b></div>
            </div>

            <?php if (!empty($topChats)): ?>
            <div class="card">
                <b>🔥 Самые активные чаты</b>
                <?php foreach ($topChats as $chat): ?>
                    <div class="row-between">
                        <span><?= htmlspecialchars($chat['name'] ?? 'Чат') ?></span>
                        <b><?= (int)($chat['count'] ?? 0) ?> сообщ.</b>
                    </div>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>
                        <form method="POST" style="margin-top: 14px; text-align: center;">
                <button type="submit" name="generate_stats" value="1" class="btn-primary" style="width: 100%; padding: 14px; font-size: 15px;">
                    🔄 Обновить итоги
                </button>
            </form>
        <?php else: ?>
            <div class="card reveal-box">
                <div style="font-size:42px; margin-bottom:10px;">📊</div>
                <div style="font-size:18px; font-weight:700; margin-bottom:8px;">Твои итоги готовы к подсчёту!</div>
                <div class="muted-fact" style="margin-bottom:20px;">Нажми на кнопку ниже, чтобы открыть статистику и попасть в общий рейтинг игроков.</div>
                <form method="POST">
                    <button type="submit" name="generate_stats" value="1" class="btn-glow">✨ Показать итоги</button>
                </form>
            </div>
        <?php endif; ?>
    </div>

    <!-- 2. ВКЛАДКА РЕЙТИНГ -->
    <div id="tab-top" class="tab-section <?= $activeTab === 'top' ? 'active' : '' ?>">
        <h2 class="page-title">🏆 Глобальный рейтинг</h2>
        <div class="card">
            <b>🔍 Поиск игрока по номеру места</b>
            <form method="GET" class="search-form">
                <?php if ($userId > 0): ?><input type="hidden" name="user_id" value="<?= $userId ?>"><?php endif; ?>
                <?php if ($tgName !== ''): ?><input type="hidden" name="name" value="<?= htmlspecialchars($tgName) ?>"><?php endif; ?>
                <?php if ($tgUser !== ''): ?><input type="hidden" name="username" value="<?= htmlspecialchars($tgUser) ?>"><?php endif; ?>
                <?php if ($tgPhoto !== ''): ?><input type="hidden" name="photo" value="<?= htmlspecialchars($tgPhoto) ?>"><?php endif; ?>
                <input type="number" name="place" min="1" placeholder="Например: 154" value="<?= $searchedPlace ?? '' ?>" required>
                <button type="submit" class="btn-primary">Найти</button>
            </form>

            <?php if ($searchedPlace !== null): ?>
                <div style="margin-top: 12px;">
                    <?php if ($foundPlayer): ?>
                        ✅ Место <b>#<?= $searchedPlace ?></b>: <b><?= htmlspecialchars($foundPlayer['username'] ?? 'Игрок') ?></b> — 🪙 <?= (int)$foundPlayer['coins'] ?> монет
                    <?php else: ?>
                        ❌ По месту <b>#<?= $searchedPlace ?></b> ничего не найдено.
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </div>

        <div class="card">
            <b>📊 Таблица лидеров</b>
            <div class="grid-head">
                <span>#</span>
                <span>пользов.</span>
                <span>Сообщ.</span>
                <span>Монеты</span>
            </div>
            <?php if (empty($topLeaders)): ?>
                <div style="padding:12px 0; color:var(--text-muted);">Пока нет игроков — нажми «Показать итоги», чтобы стать первым!</div>
            <?php else: ?>
                <?php foreach ($topLeaders as $idx => $leader): ?>
                    <div class="grid-row">
                        <b><?= $idx + 1 ?></b>
                        <span><?= htmlspecialchars($leader['username'] ?? 'Игрок') ?></span>
                        <span><?= number_format((int)$leader['total_messages'], 0, '', ' ') ?></span>
                        <b class="gold-num">🪙 <?= (int)$leader['coins'] ?></b>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>

    <!-- 3. ВКЛАДКА ВАЛЮТА -->
    <div id="tab-coins" class="tab-section">
        <h2 class="page-title">🪙 Моя валюта</h2>
        <div class="card" style="text-align:center;">
            <div>Твой текущий баланс</div>
                                <div class="big-num gold-num"><?= $currentUser ? (int)$currentUser['coins'] : 0 ?></div>
            <div class="muted-fact">Чем больше монет, тем выше твоя строчка в таблице лидеров!</div>
        </div>
        <div class="card">
            <b>📌 Как получить монеты:</b>
            <div class="row-between"><span>💬 Каждые 10 000 сообщений</span><b class="gold-num">+10 🪙</b></div>
            <div class="row-between"><span>⭐ Каждая потраченная звезда</span><b class="gold-num">+1 🪙</b></div>
        </div>
    </div>

    <!-- 4. ВКЛАДКА АККАУНТ -->
    <div id="tab-account" class="tab-section">
        <div class="profile-header">
            <div class="avatar-wrap" id="avatar-box">
                <?php if ($tgPhoto !== ''): ?>
                    <img src="<?= htmlspecialchars($tgPhoto) ?>" class="avatar-img" alt="" onerror="this.parentElement.innerHTML='<div class=\'avatar-fallback\'><?= htmlspecialchars($firstLetter) ?></div>'">
                <?php else: ?>
                    <div class="avatar-fallback" id="avatar-letter"><?= htmlspecialchars($firstLetter) ?></div>
                <?php endif; ?>
            </div>
            <h1 class="profile-name" id="tg-name"><?= htmlspecialchars($displayName) ?></h1>
            <div class="profile-sub" id="tg-username">@<?= htmlspecialchars($displayUser) ?></div>
        </div>

        <div class="card">
            <div class="row-between">
                <span>🏆 Место в рейтинге</span>
                <b><?= $currentUser ? "#$userRank из $totalUsers" : '--' ?></b>
            </div>
            <div class="row-between">
                <span>⭐ Звёзды на аккаунте</span>
                <b class="gold-num"><?= $currentUser ? max(0, (int)$currentUser['stars_bought'] - (int)$currentUser['stars_spent']) : 0 ?> ⭐</b>
            </div>
            <div class="row-between">
                <span>⏱ Время сегодня в Telegram</span>
                <b><?= $todayHours ?> ч. <?= $todayMins ?> мин.</b>
            </div>
        </div>
    </div>

    <footer>© 2026 ddjkas. Все права защищены.</footer>
</div>

<nav class="bottom-nav">
    <button class="nav-btn <?= $activeTab === 'stats' ? 'active' : '' ?>" onclick="switchTab('stats', this)">
        <span class="icon">✨</span>
        <span>Итоги</span>
    </button>
    <button class="nav-btn <?= $activeTab === 'top' ? 'active' : '' ?>" onclick="switchTab('top', this)">
        <span class="icon">🏆</span>
        <span>Рейтинг</span>
    </button>
    <button class="nav-btn" onclick="switchTab('coins', this)">
        <span class="icon">🪙</span>
        <span>Валюта</span>
    </button>
    <button class="nav-btn" onclick="switchTab('account', this)">
        <span class="icon">👤</span>
        <span>Аккаунт</span>
    </button>
</nav>

<script>
    if (window.Telegram && window.Telegram.WebApp) {
        const tg = window.Telegram.WebApp;
        tg.expand();
        const user = tg.initDataUnsafe && tg.initDataUnsafe.user;
        if (user) {
            const fullName = [user.first_name, user.last_name].filter(Boolean).join(' ');
            if (fullName) document.getElementById('tg-name').textContent = fullName;
            if (user.username) document.getElementById('tg-username').textContent = '@' + user.username;
            if (user.photo_url) {
                const img = document.createElement('img');
                img.src = user.photo_url;
                img.className = 'avatar-img';
                img.alt = '';
                const box = document.getElementById('avatar-box');
                box.innerHTML = '';
                box.appendChild(img);
            }
        }
    }

    function switchTab(tabName, btn) {
        document.querySelectorAll('.tab-section').forEach(el => el.classList.remove('active'));
        document.querySelectorAll('.nav-btn').forEach(el => el.classList.remove('active'));
        document.getElementById('tab-' + tabName).classList.add('active');
        btn.classList.add('active');
    }

    document.querySelectorAll('.big-num[data-target]').forEach(el => {
        const target = parseInt(el.getAttribute('data-target'), 10);
        let current = 0;
        const step = Math.max(1, Math.ceil(target / 40));
        const timer = setInterval(() => {
            current += step;
            if (current >= target) {
                el.textContent = target.toLocaleString('ru-RU');
                clearInterval(timer);
            } else {
                el.textContent = current.toLocaleString('ru-RU');
            }
        }, 25);
    });
</script>
</body>
</html>
