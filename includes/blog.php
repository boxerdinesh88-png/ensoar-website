<?php
// Blog cards shared by blog.php and the home page (posts come from admin → Blog posts, data/posts.json).
require_once __DIR__ . '/store.php';
require_once __DIR__ . '/config.php';

/** Card for the blog list, related posts and the home page. */
function blog_card(array $p, bool $featured = false): string {
    $url = h('blog.php?p=' . rawurlencode($p['slug']));
    $media = $p['image'] !== '' ? '<img src="' . h($p['image']) . '" alt="" loading="lazy">'
                                : '<span class="blog-media-empty"><img src="img/logo.png" alt=""></span>';
    return '<article class="blog-card' . ($featured ? ' is-featured' : '') . '">'
        . '<a href="' . $url . '" class="blog-media" tabindex="-1" aria-hidden="true">' . $media
        . '<span class="blog-date"><strong>' . date('d', $p['created']) . '</strong>' . date('M Y', $p['created']) . '</span></a>'
        . '<div class="blog-text"><div class="blog-meta">' . ($featured ? '<span class="blog-tag">Latest</span>' : '')
        . '<span>' . icon('clock') . ' ' . reading_time($p['body']) . ' min read</span></div>'
        . '<h3><a href="' . $url . '">' . h($p['title']) . '</a></h3>'
        . '<p>' . h(post_summary($p, $featured ? 240 : 140)) . '</p>'
        . '<span class="more">Read article ' . icon('arrow') . '</span></div></article>';
}

/** Up to $n other posts, most shared title/summary words first, then newest. */
function related_posts(array $post, array $posts, int $n = 3): array {
    $stop = ['with', 'from', 'that', 'this', 'your', 'have', 'what', 'about', 'into', 'their', 'ensoar', 'loan', 'loans', 'more', 'over'];
    $words = function ($p) use ($stop) {
        preg_match_all('/[a-z0-9]{4,}/', strtolower($p['title'] . ' ' . $p['excerpt']), $m);
        return array_diff(array_unique($m[0]), $stop);
    };
    $mine = $words($post);
    $scored = [];
    foreach ($posts as $i => $p) if ($p['id'] !== $post['id']) $scored[] = ['s' => count(array_intersect($mine, $words($p))), 'i' => $i, 'p' => $p];
    usort($scored, fn($a, $b) => $a['s'] !== $b['s'] ? $b['s'] - $a['s'] : $a['i'] - $b['i']);
    return array_map(fn($s) => $s['p'], array_slice($scored, 0, $n));
}
