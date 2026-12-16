<?php
declare(strict_types=1);

final class ContentRepository
{
    public static function posts(bool $admin = false, ?int $limit = null): array
    {
        $sql = 'SELECT p.*, c.name AS category_name, c.name_vi AS category_name_vi FROM posts p LEFT JOIN categories c ON c.id=p.category_id';
        if (!$admin) $sql .= " WHERE p.status='published' AND (p.published_at IS NULL OR p.published_at<=NOW())";
        $sql .= ' ORDER BY p.featured DESC, COALESCE(p.published_at,p.created_at,p.updated_at) DESC';
        if ($limit !== null) $sql .= ' LIMIT ' . max(1, (int)$limit);
        return db()->query($sql)->fetchAll();
    }
    public static function featuredPosts(int $limit = 6): array
    {
        $stmt=db()->prepare("SELECT p.*,c.name AS category_name,c.name_vi AS category_name_vi FROM posts p LEFT JOIN categories c ON c.id=p.category_id WHERE p.featured=1 AND p.status='published' AND (p.published_at IS NULL OR p.published_at<=NOW()) ORDER BY COALESCE(p.published_at,p.created_at,p.updated_at) DESC LIMIT ?");
        $stmt->bindValue(1,max(1,$limit),PDO::PARAM_INT);$stmt->execute();return $stmt->fetchAll();
    }
    public static function archivePosts(): array
    {
        return db()->query("SELECT p.*,c.name AS category_name,c.name_vi AS category_name_vi,c.slug AS category_slug FROM posts p LEFT JOIN categories c ON c.id=p.category_id WHERE p.status='published' AND (p.published_at IS NULL OR p.published_at<=NOW()) ORDER BY COALESCE(p.published_at,p.created_at,p.updated_at) DESC")->fetchAll();
    }
    public static function recentPosts(int $limit = 5): array
    {
        $stmt=db()->prepare("SELECT p.id,p.title,p.title_vi,p.slug,p.published_at,p.created_at FROM posts p WHERE p.status='published' AND (p.published_at IS NULL OR p.published_at<=NOW()) ORDER BY COALESCE(p.published_at,p.created_at,p.updated_at) DESC LIMIT ?");
        $stmt->bindValue(1,max(1,$limit),PDO::PARAM_INT);$stmt->execute();return $stmt->fetchAll();
    }
    public static function postBySlug(string $slug): ?array
    {
        $stmt = db()->prepare("SELECT p.*, c.name AS category_name, c.name_vi AS category_name_vi, c.slug AS category_slug FROM posts p LEFT JOIN categories c ON c.id=p.category_id WHERE p.slug=? AND p.status='published' AND (p.published_at IS NULL OR p.published_at<=NOW()) LIMIT 1");
        $stmt->execute([$slug]); return $stmt->fetch() ?: null;
    }
    public static function categories(): array { return db()->query('SELECT c.*, (SELECT COUNT(*) FROM posts p WHERE p.category_id=c.id AND p.status=\'published\') AS post_count FROM categories c ORDER BY c.sort_order,c.name')->fetchAll(); }
    public static function category(string $slug): ?array
    {
        $stmt = db()->prepare('SELECT * FROM categories WHERE slug=? LIMIT 1'); $stmt->execute([$slug]); return $stmt->fetch() ?: null;
    }
    public static function categoryPosts(int $id): array
    {
        $stmt = db()->prepare("SELECT p.*,c.name AS category_name,c.name_vi AS category_name_vi FROM posts p LEFT JOIN categories c ON c.id=p.category_id WHERE p.category_id=? AND p.status='published' AND (p.published_at IS NULL OR p.published_at<=NOW()) ORDER BY COALESCE(p.published_at,p.created_at,p.updated_at) DESC");
        $stmt->execute([$id]); return $stmt->fetchAll();
    }
    public static function menus(): array { return db()->query('SELECT * FROM menu_items WHERE is_visible=1 ORDER BY sort_order,id')->fetchAll(); }
    public static function defaultCategoryBanner(string $slug): ?string
    {
        $map = [
            'buddhism' => 'img/59979e5305fa85a4dceb.jpg',
            'business' => 'img/11ebd42a4f83cfdd9692.jpg',
            'health' => 'img/93a8bc6c27c5a79bfed4.jpg',
            'love-life' => 'img/b47cfcb96710e74ebe01.jpg',
            'personal-story' => 'img/b9f97042ebeb6bb532fa.jpg',
        ];
        return $map[$slug] ?? null;
    }
    public static function categoryBanner(array $category): ?string
    {
        $custom = trim((string)($category['image_path'] ?? ''));
        if ($custom !== '') return $custom;
        return self::defaultCategoryBanner((string)($category['slug'] ?? ''));
    }
    public static function categoryKicker(string $slug): array
    {
        $map = [
            'buddhism' => ['MINDFULNESS · COMPASSION · INNER PEACE', 'CHÁNH NIỆM · TỪ BI · BÌNH AN NỘI TÂM'],
            'business' => ['CAREER · COURAGE · GLOBAL JOURNEY', 'SỰ NGHIỆP · DŨNG CẢM · HÀNH TRÌNH THẾ GIỚI'],
            'health' => ['NOURISH · MOVE · RESTORE', 'NUÔI DƯỠNG · VẬN ĐỘNG · PHỤC HỒI'],
            'love-life' => ['CONNECTION · LOVE · EVERYDAY LIFE', 'KẾT NỐI · TÌNH YÊU · ĐỜI SỐNG HẰNG NGÀY'],
            'personal-story' => ['MEMORIES · GROWTH · LIFE', 'KỶ NIỆM · TRƯỞNG THÀNH · CUỘC SỐNG'],
        ];
        return $map[$slug] ?? ['CATEGORY', 'CHUYÊN MỤC'];
    }
    public static function pageBySlug(string $slug): ?array
    {
        $stmt = db()->prepare("SELECT * FROM pages WHERE slug=? AND status='published' LIMIT 1"); $stmt->execute([$slug]); return $stmt->fetch() ?: null;
    }
}
