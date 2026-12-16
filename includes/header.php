<?php
$basePath = $basePath ?? '';
$pageTitle = $pageTitle ?? 'Healthy with Linh';
$pageDescription = $pageDescription ?? 'Mindful living, wellness and personal stories.';
$activeNav = $activeNav ?? '';
$navItems = [
    ['home', 'Home', 'Trang chủ', 'index.php'],
    ['about', 'About', 'Giới thiệu', 'about.php'],
    ['buddhism', 'Buddhism in Me', 'Phật Pháp Trong Tôi', 'categories/buddhism.php'],
    ['business', 'Business & Career', 'Sự Nghiệp & Kinh Doanh', 'categories/business.php'],
    ['health', 'Health', 'Sức Khỏe', 'categories/health.php'],
    ['love', 'Love Life', 'Cuộc Sống & Tình Yêu', 'categories/love-life.php'],
    ['personal', 'Personal Story', 'Câu Chuyện Cá Nhân', 'categories/personal-story.php'],
];
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="<?= htmlspecialchars($pageDescription) ?>">
    <title><?= htmlspecialchars($pageTitle) ?></title>
    <script>
      (function(){
        try {
          var lang = localStorage.getItem('linh-language') === 'vi' ? 'vi' : 'en';
          document.documentElement.lang = lang;
        } catch (e) {
          document.documentElement.lang = 'en';
        }
      })();
    </script>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:ital,wght@0,400;0,500;0,600;1,400&family=Inter:wght@400;500;600&family=Lora:ital,wght@0,400;0,500;1,400&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= $basePath ?>assets/theme.css?v=20261211p">
    <link rel="stylesheet" href="<?= $basePath ?>assets/components.css?v=20261211p">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
    <script src="<?= $basePath ?>assets/common.js?v=20261211g" defer></script>
</head>
<body>
<div class="announcement-bar">
    <button type="button" data-open-newsletter>
        <span data-lang="en">Sign up for a free recipe e-book →</span>
        <span data-lang="vi">Đăng ký nhận miễn phí e-book công thức →</span>
    </button>
</div>
<header class="site-header">
    <div class="nav-wrap">
        <button class="mobile-menu-button" type="button" aria-label="Open menu" aria-expanded="false">
            <span></span><span></span><span></span>
        </button>
        <nav class="nav-links" aria-label="Primary navigation">
            <?php foreach ($navItems as [$key, $labelEn, $labelVi, $href]): ?>
                <a class="<?= $activeNav === $key ? 'active' : '' ?>" href="<?= $basePath . $href ?>" data-nav-en="<?= htmlspecialchars($labelEn) ?>" data-nav-vi="<?= htmlspecialchars($labelVi) ?>"></a>
            <?php endforeach; ?>
        </nav>
        <div class="header-actions">
            <div class="lang-toggle" aria-label="Language selector">
                <button type="button" data-lang-button="en" class="active">EN</button>
                <button type="button" data-lang-button="vi">VI</button>
            </div>
        </div>
    </div>
    <nav class="mobile-menu" aria-label="Mobile navigation">
        <?php foreach ($navItems as [$key, $labelEn, $labelVi, $href]): ?>
            <a class="<?= $activeNav === $key ? 'active' : '' ?>" href="<?= $basePath . $href ?>" data-nav-en="<?= htmlspecialchars($labelEn) ?>" data-nav-vi="<?= htmlspecialchars($labelVi) ?>"></a>
        <?php endforeach; ?>
    </nav>
</header>
<main>
