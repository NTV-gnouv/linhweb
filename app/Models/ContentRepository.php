<?php
declare(strict_types=1);

final class ContentRepository
{
    public static function posts(bool $admin = false, ?int $limit = null): array
    {
        $sql = 'SELECT p.*, c.name AS category_name, c.name_vi AS category_name_vi FROM posts p LEFT JOIN categories c ON c.id=p.category_id';
        if (!$admin) $sql .= " WHERE p.status='published' AND (p.published_at IS NULL OR p.published_at<=NOW())";
        $sql .= ' ORDER BY p.featured DESC, COALESCE(p.published_at,p.created_at) DESC';
        if ($limit !== null) $sql .= ' LIMIT ' . max(1, (int)$limit);
        return db()->query($sql)->fetchAll();
    }
    public static function featuredPosts(int $limit = 6): array
    {
        $stmt=db()->prepare("SELECT p.*,c.name AS category_name,c.name_vi AS category_name_vi FROM posts p LEFT JOIN categories c ON c.id=p.category_id WHERE p.featured=1 AND p.status='published' AND (p.published_at IS NULL OR p.published_at<=NOW()) ORDER BY COALESCE(p.published_at,p.created_at) DESC LIMIT ?");
        $stmt->bindValue(1,max(1,$limit),PDO::PARAM_INT);$stmt->execute();return $stmt->fetchAll();
    }
    public static function archivePosts(): array
    {
        return db()->query("SELECT p.*,c.name AS category_name,c.name_vi AS category_name_vi,c.slug AS category_slug FROM posts p LEFT JOIN categories c ON c.id=p.category_id WHERE p.status='published' AND (p.published_at IS NULL OR p.published_at<=NOW()) ORDER BY COALESCE(p.published_at,p.created_at) DESC")->fetchAll();
    }
    public static function recentPosts(int $limit = 5): array
    {
        $stmt=db()->prepare("SELECT p.id,p.title,p.title_vi,p.slug,p.published_at,p.created_at FROM posts p WHERE p.status='published' AND (p.published_at IS NULL OR p.published_at<=NOW()) ORDER BY COALESCE(p.published_at,p.created_at) DESC LIMIT ?");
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
        $stmt = db()->prepare("SELECT p.*,c.name AS category_name,c.name_vi AS category_name_vi FROM posts p LEFT JOIN categories c ON c.id=p.category_id WHERE p.category_id=? AND p.status='published' AND (p.published_at IS NULL OR p.published_at<=NOW()) ORDER BY COALESCE(p.published_at,p.created_at) DESC");
        $stmt->execute([$id]); return $stmt->fetchAll();
    }
    public static function menus(): array { return db()->query('SELECT * FROM menu_items WHERE is_visible=1 ORDER BY sort_order,id')->fetchAll(); }
    public static function pageBySlug(string $slug): ?array
    {
        $stmt = db()->prepare("SELECT * FROM pages WHERE slug=? AND status='published' LIMIT 1"); $stmt->execute([$slug]); return $stmt->fetch() ?: null;
    }
}
