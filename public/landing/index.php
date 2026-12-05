<?php
declare(strict_types=1);

/**
 * Лендинг GrowSKU.
 * Работает независимо от основного приложения — не трогает его роутер, БД и авторизацию.
 * Настройки телеграм-бота лежат в landing_config.php (в корне проекта, вне public/).
 */

$configPath = dirname(__DIR__, 2) . '/landing_config.php';
$cfg = file_exists($configPath) ? require $configPath : ['bot_token' => '', 'chat_id' => ''];

function e(string $v): string {
    return htmlspecialchars($v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

// ---------- Обработка отправки формы ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json; charset=UTF-8');

    if (!empty($_POST['website'] ?? '')) {
        echo json_encode(['ok' => true]);
        exit;
    }

    $name    = trim((string)($_POST['name'] ?? ''));
    $contact = trim((string)($_POST['contact'] ?? ''));
    $message = trim((string)($_POST['message'] ?? ''));

    if ($name === '' || $contact === '') {
        http_response_code(422);
        echo json_encode(['ok' => false, 'error' => 'Заповніть ім\'я та контакт']);
        exit;
    }
    if (mb_strlen($name) > 200 || mb_strlen($contact) > 200 || mb_strlen($message) > 2000) {
        http_response_code(422);
        echo json_encode(['ok' => false, 'error' => 'Занадто довге значення поля']);
        exit;
    }

    if (empty($cfg['bot_token']) || empty($cfg['chat_id'])) {
        http_response_code(500);
        echo json_encode(['ok' => false, 'error' => 'Форма ще не налаштована, спробуйте пізніше']);
        exit;
    }

    $text = "🆕 Нова заявка GrowSKU\n"
        . "Имя: {$name}\n"
        . "Контакт: {$contact}\n"
        . ($message !== '' ? "Сообщение: {$message}\n" : '')
        . 'Время: ' . date('Y-m-d H:i:s');

    $sent = send_telegram_message((string)$cfg['bot_token'], (string)$cfg['chat_id'], $text);

    if (!$sent) {
        http_response_code(502);
        echo json_encode(['ok' => false, 'error' => 'Не вдалося надіслати заявку, спробуйте пізніше']);
        exit;
    }

    echo json_encode(['ok' => true]);
    exit;
}

function send_telegram_message(string $token, string $chatId, string $text): bool
{
    $url = 'https://api.telegram.org/bot' . $token . '/sendMessage';
    $payload = http_build_query([
        'chat_id' => $chatId,
        'text'    => $text,
    ]);
    $context = stream_context_create([
        'http' => [
            'method'  => 'POST',
            'header'  => "Content-Type: application/x-www-form-urlencoded\r\n",
            'content' => $payload,
            'timeout' => 10,
            'ignore_errors' => true,
        ],
        'ssl' => [
            'verify_peer'      => true,
            'verify_peer_name' => true,
        ],
    ]);
    $result = @file_get_contents($url, false, $context);
    if ($result === false) return false;
    $data = json_decode($result, true);
    return is_array($data) && !empty($data['ok']);
}
?>
<!DOCTYPE html>
<html lang="ru">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>GrowSKU — каталог, который не нужно собирать руками</title>
<meta name="description" content="GrowSKU забирает фиды поставщиков, защищает ручную работу менеджеров от перезаписи и выгружает готовый каталог на маркетплейсы и витрину — без разработчика на вашей стороне.">
<link rel="icon" href="../favicon.ico" sizes="any">
<link rel="icon" type="image/png" sizes="32x32" href="../assets/img/logo-icon-32.png">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&family=IBM+Plex+Mono:wght@400;500;600&display=swap" rel="stylesheet">
<link rel="stylesheet" href="style.css">
</head>
<body>

<header class="nav" id="nav">
  <div class="nav-inner">
    <a href="#top" class="brand">
      <img class="brand-icon" src="../assets/img/logo-icon-64.png" alt="" width="24" height="24">
      <b class="brand-name">grow<span class="accent">sku</span></b>
    </a>
    <nav class="nav-links">
      <a href="#how">Как это работает</a>
      <a href="#edge">Чем мы отличаемся</a>
      <a href="#pricing">Цены</a>
      <a href="../login" class="nav-login">Есть подписка? Войти</a>
      <a href="#form" class="btn btn-cta">Оставить заявку</a>
    </nav>
  </div>
</header>

<main id="top">

  <section class="hero">
    <div class="hero-inner">
      <div class="hero-copy">
        <span class="hero-kicker reveal"><span class="dot"></span> Для магазинов с несколькими поставщиками</span>
        <h1 class="reveal" style="--d:.05s">Один каталог.<br>Сколько угодно<br><span class="hl">поставщиков.</span></h1>
        <p class="hero-sub reveal" style="--d:.1s">GrowSKU собирает XML/YML/CSV-фиды поставщиков по расписанию, применяет вашу наценку и категории — и отдаёт готовый каталог на витрину и маркетплейсы. Без ручной сверки прайсов и без разработчика на вашей стороне.</p>
        <div class="hero-cta reveal" style="--d:.15s">
          <a href="#form" class="btn btn-primary btn-lg">Оставить заявку</a>
          <a href="#how" class="btn btn-outline btn-lg">Как это работает</a>
        </div>
        <p class="hero-note reveal" style="--d:.18s">Подключение — ссылка на фид, без интеграции и без разработчика с вашей стороны.</p>
        <div class="hero-stats reveal" style="--d:.2s">
          <div><b>XML · YML · CSV</b><span>любые фиды поставщиков</span></div>
          <div><b>5+</b><span>площадок с одного каталога</span></div>
          <div><b>24/7</b><span>синхронизация по расписанию</span></div>
        </div>
      </div>

      <div class="hero-visual reveal" style="--d:.15s">
        <div class="manifest" id="manifest">
          <div class="manifest-head">
            <span>supplier_sync.log</span>
            <span class="live"><span></span> синхронизация</span>
          </div>
          <div class="manifest-body">
            <div class="m-row m-head"><span>Товар</span><span>Источник</span><span>Цена</span><span>Статус</span></div>
            <div class="m-row" style="--rd:.1s"><span class="m-name">Гроубокс 80×80×160</span><span class="m-src">mma.xml</span><span class="m-price">2 340 ₴</span><span class="m-stat ok"><i></i> ок</span></div>
            <div class="m-row" style="--rd:.3s"><span class="m-name">LED-светильник 240W</span><span class="m-src">tdb.yml</span><span class="m-price">4 890 ₴</span><span class="m-stat ok"><i></i> ок</span></div>
            <div class="m-row" style="--rd:.5s"><span class="m-name">Вентилятор канальный</span><span class="m-src">feed.xml</span><span class="m-price">1 120 ₴</span><span class="m-stat sync"><i></i> синк…</span></div>
            <div class="m-row" style="--rd:.7s"><span class="m-name">Фильтр угольный 150</span><span class="m-src">prайс.csv</span><span class="m-price">980 ₴</span><span class="m-stat ok"><i></i> ок</span></div>
          </div>
          <div class="manifest-foot">
            <span>4 поставщика · 12 480 товаров</span>
            <span><b>847 обновлено</b> · только что</span>
          </div>
        </div>
        <div class="hero-visual-tag"><b>0 строк кода</b>чтобы подключить вашу платформу к каталогу</div>
      </div>
    </div>
  </section>

  <section class="marquee">
    <div class="marquee-top">Готовый экспорт под —</div>
    <div class="marquee-wrap">
      <div class="marquee-track">
        <span>Prom.ua</span><span>Rozetka</span><span>Hotline</span><span>Kasta</span><span>Allo</span><span>Google Merchant</span><span>Facebook Catalog</span><span>Horoshop</span><span>OpenCart</span><span>PrestaShop</span><span>своя витрина</span>
        <span>Prom.ua</span><span>Rozetka</span><span>Hotline</span><span>Kasta</span><span>Allo</span><span>Google Merchant</span><span>Facebook Catalog</span><span>Horoshop</span><span>OpenCart</span><span>PrestaShop</span><span>своя витрина</span>
      </div>
    </div>
  </section>

  <section class="situation">
    <div class="section-inner">
      <div class="section-label reveal"><b>01</b> Узнаёте себя?</div>
      <h2 class="reveal" style="--d:.05s">Три ситуации, в которых каталог начинает жить своей жизнью</h2>
      <div class="sit-grid">
        <div class="sit-card reveal">
          <span class="sit-idx">01 / поставщики</span>
          <h3>5+ поставщиков, у каждого свой формат</h3>
          <p>Один шлёт XML, другой YML с другой структурой категорий, третий — просто Excel раз в неделю. Свести это в один каталог руками — отдельная работа на полдня в неделю, которая не заканчивается никогда.</p>
          <span class="sit-fix">→ GrowSKU разбирает любой формат сам</span>
        </div>
        <div class="sit-card reveal" style="--d:.06s">
          <span class="sit-idx">02 / каналы</span>
          <h3>Продаёте на сайте, Prom и Rozetka одновременно</h3>
          <p>У каждой площадки свои категории, свои требования к фиду, а цена и остаток должны совпадать везде. Любое ручное обновление — это три разных действия вместо одного.</p>
          <span class="sit-fix">→ один каталог, фиды под каждую площадку сами</span>
        </div>
        <div class="sit-card reveal" style="--d:.12s">
          <span class="sit-idx">03 / контент</span>
          <h3>Менеджер вычитал карточку, а прайс её переписал</h3>
          <p>Поставщик обновил фид — и ручная работа по описанию, фото, характеристикам пропала без следа. Никто не узнаёт об этом, пока не заметит клиент на сайте.</p>
          <span class="sit-fix">→ правки менеджера не стираются обновлением прайса</span>
        </div>
      </div>
    </div>
  </section>

  <section id="how" class="how">
    <div class="section-inner">
      <div class="section-label reveal"><b>02</b> Процесс</div>
      <h2 class="reveal" style="--d:.05s">От фида поставщика до готового каталога</h2>
      <div class="steps">
        <div class="step reveal">
          <span class="step-num">01 — подключение</span>
          <h3>Даёте ссылку на фид</h3>
          <p>XML, YML, CSV — любой структуры. GrowSKU сам разбирает товары, категории и характеристики, без настройки парсера вручную.</p>
        </div>
        <div class="step reveal" style="--d:.08s">
          <span class="step-num">02 — правила</span>
          <h3>Задаёте наценку и маппинг</h3>
          <p>Наценка по поставщику, категории или бренду; категории поставщика сводятся к вашей структуре. Настраивается один раз.</p>
        </div>
        <div class="step reveal" style="--d:.16s">
          <span class="step-num">03 — выгрузка</span>
          <h3>Получаете фид или ссылку</h3>
          <p>Каталог обновляется сам по расписанию. На выходе — ссылка на YML-фид, которую вставляете в настройки своей платформы, и всё работает само.</p>
        </div>
      </div>
    </div>
  </section>

  <section id="edge" class="edge">
    <div class="section-inner">
      <div class="section-label reveal"><b style="color:var(--signal)">03</b> Чем мы отличаемся</div>
      <h2 class="reveal" style="--d:.05s">Не ещё одна CRM с разделом «товары»</h2>
      <p class="edge-sub reveal" style="--d:.08s">GrowSKU строился под одну задачу — держать каталог из нескольких поставщиков в порядке, а не как довесок к модулю продаж.</p>
      <div class="edge-grid">
        <div class="edge-card reveal">
          <span class="edge-tag">Подключение</span>
          <h3>Ссылка вместо интеграции</h3>
          <p>Подключение — это фид-ссылка, которую ваша платформа импортирует сама, как любой стандартный YML-фид. Не нужен разработчик, не нужно ждать техническое задание и спринт на интеграцию.</p>
          <div class="edge-vs"><span class="old">неделя на интеграцию</span><span class="new">→ 5 минут на вставку ссылки</span></div>
        </div>
        <div class="edge-card reveal" style="--d:.06s">
          <span class="edge-tag">Контент</span>
          <h3>Ручная работа не исчезает сама собой</h3>
          <p>Менеджер поправил описание или фото — при следующем обновлении прайса поставщика эти правки не затираются автоматически новой версией фида.</p>
          <div class="edge-vs"><span class="old">правки теряются молча</span><span class="new">→ защищены от перезаписи</span></div>
        </div>
        <div class="edge-card reveal" style="--d:.12s">
          <span class="edge-tag">Каналы</span>
          <h3>Один каталог — все площадки</h3>
          <p>Наценка и категории настраиваются один раз в одном месте. Экспорт под Prom, Rozetka, Google Merchant, Facebook Catalog и собственную витрину собирается из одних и тех же данных.</p>
          <div class="edge-vs"><span class="old">отдельная выгрузка под каждую</span><span class="new">→ один клик — все фиды</span></div>
        </div>
        <div class="edge-card reveal" style="--d:.18s">
          <span class="edge-tag">Масштаб</span>
          <h3>Построен для больших каталогов</h3>
          <p>Десятки тысяч товаров от многих поставщиков — не теоретический сценарий, а то, под что проектировалась система с самого начала, а не докручивалось потом.</p>
          <div class="edge-vs"><span class="old">тормозит после пары тысяч SKU</span><span class="new">→ держит десятки тысяч</span></div>
        </div>
      </div>
    </div>
  </section>

  <section id="features" class="features">
    <div class="section-inner">
      <div class="section-label reveal"><b>04</b> Возможности</div>
      <h2 class="reveal" style="--d:.05s">Что внутри</h2>
      <div class="feat-list">
        <div class="feat-row reveal">
          <h3>Автосинхронизация</h3>
          <p>Каждому поставщику — свой интервал обновления по расписанию, без ручных перезаливок файлов.</p>
        </div>
        <div class="feat-row reveal" style="--d:.03s">
          <h3>История цен и остатков</h3>
          <p>Видно, когда и как менялась цена или наличие товара у конкретного поставщика — удобно при спорах и для анализа.</p>
        </div>
        <div class="feat-row reveal" style="--d:.06s">
          <h3>Наценка и маппинг категорий</h3>
          <p>Гибкие правила наценки по поставщику, категории или бренду; сведение категорий поставщика к вашей структуре.</p>
        </div>
        <div class="feat-row reveal" style="--d:.09s">
          <h3>Экспорт под площадки</h3>
          <p>CSV, XLSX, YML — готовые фиды под разные маркетплейсы и витрину из одного и того же каталога.</p>
        </div>
        <div class="feat-row reveal" style="--d:.12s">
          <h3>Поиск дублей</h3>
          <p>Находит товары с одинаковым артикулом или штрихкодом от разных поставщиков, чтобы не плодить задвоенные карточки.</p>
        </div>
        <div class="feat-row reveal" style="--d:.15s">
          <h3>Мультиязычные карточки</h3>
          <p>Отдельные версии названия и описания для UA/RU/EN-витрин с черновиком автоперевода.</p>
        </div>
        <div class="feat-row reveal" style="--d:.18s">
          <h3>Вебхуки и API</h3>
          <p>Уведомления и REST API при создании товара, изменении цены или остатка — для своей CRM или сайта.</p>
        </div>
      </div>
    </div>
  </section>

  <section id="pricing" class="pricing">
    <div class="section-inner">
      <div class="section-label reveal"><b>05</b> Тарифы</div>
      <h2 class="reveal" style="--d:.05s">Цена растёт вместе с объёмом, не с числом пользователей</h2>
      <p class="pricing-sub reveal" style="--d:.08s">Оплата помесячно, без скрытых платежей. Для каталогов от 10 000 товаров и нескольких каналов продаж условия обсуждаются индивидуально.</p>

      <div class="pricing-grid">
        <div class="price-card reveal">
          <h3>Стандарт</h3>
          <p class="price-desc">Один магазин, один-два канала продаж.</p>
          <div class="price-value"><span class="price-num">$100</span><span class="price-period">/мес</span></div>
          <a href="#form" class="btn btn-outline btn-block">Оставить заявку</a>
          <ul class="price-list">
            <li>До 5 поставщиков</li>
            <li>Автосинхронизация по расписанию</li>
            <li>Экспорт CSV / XLSX / YML</li>
            <li>История цен и остатков</li>
          </ul>
        </div>

        <div class="price-card price-card-pop reveal" style="--d:.08s">
          <span class="price-badge">Выбирают чаще всего</span>
          <h3>Про</h3>
          <p class="price-desc">Продажи на нескольких площадках сразу.</p>
          <div class="price-value"><span class="price-num">$200</span><span class="price-period">/мес</span></div>
          <a href="#form" class="btn btn-primary btn-block">Оставить заявку</a>
          <ul class="price-list">
            <li>До 20 поставщиков</li>
            <li>Всё из тарифа «Стандарт»</li>
            <li>Наценка и маппинг категорий</li>
            <li>Вебхуки на изменения</li>
            <li>Приоритетная поддержка</li>
          </ul>
        </div>

        <div class="price-card reveal" style="--d:.16s">
          <h3>Бизнес</h3>
          <p class="price-desc">Большие каталоги, агентства, несколько клиентов.</p>
          <div class="price-value"><span class="price-num">от $350</span><span class="price-period">/мес</span></div>
          <span class="price-note">зависит от объёма и числа каналов</span>
          <a href="#form" class="btn btn-outline btn-block">Обсудить условия</a>
          <ul class="price-list">
            <li>Неограниченно поставщиков</li>
            <li>Всё из тарифа «Про»</li>
            <li>Несколько каталогов / клиентов</li>
            <li>Персональная настройка под задачи</li>
            <li>Выделенная поддержка</li>
          </ul>
        </div>
      </div>
    </div>
  </section>

  <section class="cta-band">
    <div class="cta-box reveal">
      <div>
        <h2>Подключаем каталог под ключ</h2>
        <p>Разбираем фиды ваших поставщиков, настраиваем наценку и маппинг категорий, отдаём ссылку на готовый экспорт. Дальше каталог обновляется сам.</p>
      </div>
      <a href="#form" class="btn btn-dark btn-lg">Оставить заявку</a>
    </div>
  </section>

  <section class="compare">
    <div class="section-inner">
      <div class="section-label reveal"><b>06</b> На практике</div>
      <h2 class="reveal" style="--d:.05s">Как обычно устроен каталог — и как с GrowSKU</h2>
      <div class="compare-table reveal" style="--d:.08s">
        <div class="compare-row compare-head">
          <span></span>
          <span>Вручную / в CRM</span>
          <span>С GrowSKU</span>
        </div>
        <div class="compare-row">
          <span class="compare-label">Обновление цен и остатков</span>
          <span class="compare-bad">Руками, раз в день-два</span>
          <span class="compare-good">Автоматически по расписанию</span>
        </div>
        <div class="compare-row">
          <span class="compare-label">Разные форматы поставщиков</span>
          <span class="compare-bad">Свой скрипт или Excel под каждый</span>
          <span class="compare-good">Один каталог для всех фидов</span>
        </div>
        <div class="compare-row">
          <span class="compare-label">Категории под площадки</span>
          <span class="compare-bad">Сводите вручную при каждой выгрузке</span>
          <span class="compare-good">Маппинг настраивается один раз</span>
        </div>
        <div class="compare-row">
          <span class="compare-label">Подключение к сайту</span>
          <span class="compare-bad">Техзадание и спринт разработки</span>
          <span class="compare-good">Ссылка на фид, вставляется сама</span>
        </div>
        <div class="compare-row">
          <span class="compare-label">Контент после обновления прайса</span>
          <span class="compare-bad">Может перезаписаться без следа</span>
          <span class="compare-good">Ручные правки под защитой</span>
        </div>
        <div class="compare-row">
          <span class="compare-label">Время на поддержание каталога</span>
          <span class="compare-bad">Часы в неделю</span>
          <span class="compare-good">Минуты на настройку правил</span>
        </div>
      </div>
    </div>
  </section>

  <section class="faq">
    <div class="section-inner">
      <div class="section-label reveal"><b>07</b> Вопросы</div>
      <h2 class="reveal" style="--d:.05s">Что обычно спрашивают</h2>
      <div class="faq-list">
        <details class="faq-item reveal" open>
          <summary>Сколько поставщиков можно подключить?</summary>
          <p>Ограничение зависит от тарифа: от 5 на «Стандарте» до неограниченного числа на «Бизнесе». Каждый поставщик синхронизируется независимо, по своему расписанию.</p>
        </details>
        <details class="faq-item reveal" style="--d:.05s">
          <summary>Какие форматы фидов поддерживаются?</summary>
          <p>XML и YML любой структуры, CSV, XLSX, а также фиды по прямой ссылке или с загрузкой файла вручную. Нестандартную структуру разбираем индивидуально при подключении.</p>
        </details>
        <details class="faq-item reveal" style="--d:.1s">
          <summary>Нужно ли подключать разработчика на нашей стороне?</summary>
          <p>Для большинства платформ — нет: вы получаете ссылку на готовый фид и вставляете её в настройки импорта вашей платформы, как любой стандартный YML. Разработчик нужен только для нестандартных кейсов — например, прямой push через API в самописный сайт.</p>
        </details>
        <details class="faq-item reveal" style="--d:.15s">
          <summary>Как быстро происходит синхронизация?</summary>
          <p>По расписанию, которое вы задаёте для каждого поставщика отдельно — от нескольких раз в день до раза в сутки. Изменения цены и остатков видно сразу после синхронизации.</p>
        </details>
        <details class="faq-item reveal" style="--d:.2s">
          <summary>Что будет с карточкой, если менеджер её уже отредактировал?</summary>
          <p>Ручные правки контента защищены от перезаписи при следующем обновлении прайса поставщика — цена и остаток продолжают обновляться, а то, что менеджер правил руками, сохраняется.</p>
        </details>
        <details class="faq-item reveal" style="--d:.25s">
          <summary>Можно настроить разную наценку для разных поставщиков?</summary>
          <p>Да, правила наценки задаются гибко — по поставщику, по категории или по отдельному товару, и применяются автоматически при каждом обновлении каталога.</p>
        </details>
      </div>
    </div>
  </section>

  <section id="form" class="lead">
    <div class="lead-inner">
      <div class="lead-copy reveal">
        <div class="section-label"><b>08</b> Заявка</div>
        <h2>Расскажите о вашем каталоге</h2>
        <p>Пару слов о том, с какими поставщиками работаете и куда нужно выгружать каталог — посмотрим на ваш реальный фид и покажем, как это будет выглядеть.</p>
        <ul class="lead-copy-points">
          <li>Ответим в течение рабочего дня</li>
          <li>Можем показать демо на вашем собственном фиде</li>
          <li>Для объёмных каталогов — индивидуальные условия</li>
        </ul>
      </div>
      <form id="lead-form" class="lead-form reveal" style="--d:.08s" novalidate>
        <div class="form-success" id="form-success">
          <svg viewBox="0 0 52 52" class="check-svg"><circle class="check-circle" cx="26" cy="26" r="24" fill="none"/><path class="check-mark" fill="none" d="M14 27l7 7 17-17"/></svg>
          <b>Заявка отправлена</b>
          <span>Скоро свяжемся с вами</span>
        </div>
        <div class="field">
          <label for="name">Имя</label>
          <input type="text" id="name" name="name" required autocomplete="name">
        </div>
        <div class="field">
          <label for="contact">Telegram или e-mail</label>
          <input type="text" id="contact" name="contact" required autocomplete="email">
        </div>
        <div class="field">
          <label for="message">Коротко о задаче <span class="optional">(необязательно)</span></label>
          <textarea id="message" name="message" rows="3"></textarea>
        </div>
        <input type="text" name="website" class="hp-field" tabindex="-1" autocomplete="off">
        <button type="submit" class="btn btn-primary btn-block">Отправить заявку</button>
        <p class="lead-status" id="lead-status" role="status" aria-live="polite"></p>
      </form>
    </div>
  </section>

</main>

<footer class="footer">
  <div class="footer-top">
    <div class="footer-brand">
      <div class="footer-brand-head">
        <img class="brand-icon" src="../assets/img/logo-icon-64.png" alt="" width="22" height="22">
        <b>grow<span class="accent">sku</span></b>
      </div>
      <p>Один каталог для всех поставщиков — синхронизация, наценка и выгрузка на витрину и маркетплейсы без ручной сверки прайсов.</p>
    </div>
    <div class="footer-col">
      <h4>Продукт</h4>
      <ul>
        <li><a href="#how">Как это работает</a></li>
        <li><a href="#edge">Чем мы отличаемся</a></li>
        <li><a href="#features">Возможности</a></li>
        <li><a href="#pricing">Тарифы</a></li>
      </ul>
    </div>
    <div class="footer-col">
      <h4>Площадки</h4>
      <ul>
        <li><a href="#marquee">Prom.ua · Rozetka</a></li>
        <li><a href="#marquee">Google Merchant</a></li>
        <li><a href="#marquee">Своя витрина</a></li>
      </ul>
    </div>
    <div class="footer-col">
      <h4>Начать</h4>
      <ul>
        <li><a href="#form">Оставить заявку</a></li>
        <li><a href="#faq">Частые вопросы</a></li>
        <li><a href="../login">Есть подписка? Войти</a></li>
      </ul>
    </div>
  </div>
  <div class="footer-bottom">
    <div class="footer-bottom-inner">
      <span>© <?= date('Y') ?> GrowSKU</span>
      <span>Каталог и синхронизация поставщиков для украинских интернет-магазинов</span>
    </div>
  </div>
</footer>

<script src="script.js"></script>
</body>
</html>
