<?php
// Blog: blog.php lists published posts (written in admin → Blog posts), blog.php?p=<slug> shows one post.
require __DIR__ . '/includes/store.php';
require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/blog.php';
security_headers();

$posts = array_values(array_filter(store('posts'), fn($p) => !empty($p['published'])));
$post = null;
if (isset($_GET['p'])) {
    foreach ($posts as $p) if ($p['slug'] === (string)$_GET['p']) $post = $p;
    if (!$post) http_response_code(404);
}

$page = 'blog';
if ($post) {
    $title = $post['title'] . ' | Ensoar Blog';
    $desc = post_summary($post);
    $share_url = SITE_URL . '/blog.php?p=' . rawurlencode($post['slug']);
    $og_image = $post['image'] !== '' ? SITE_URL . '/' . $post['image'] : '';
    $canonical = $share_url;
    $related = related_posts($post, $posts);
    $u = rawurlencode($share_url);
    $t = rawurlencode($post['title']);
    $shares = [
        ['WhatsApp', 'https://wa.me/?text=' . $t . '%20' . $u],
        ['LinkedIn', 'https://www.linkedin.com/sharing/share-offsite/?url=' . $u],
        ['Facebook', 'https://www.facebook.com/sharer/sharer.php?u=' . $u],
        ['X', 'https://twitter.com/intent/tweet?url=' . $u . '&text=' . $t],
    ];
} else {
    $title = isset($_GET['p']) ? 'Post not found | Ensoar Blog' : 'Blog — Car Loan Tips & News | Ensoar Pvt. Ltd.';
    $desc = 'Car loan tips, EMI guides, documentation checklists and auto finance news from Ensoar Pvt. Ltd., Ghaziabad.';
}
require 'includes/header.php';
?>
<?php if ($post): ?>
<section class="page-hero post-hero">
  <div class="hero-bg" style="background-image:url('<?= h($post['image'] !== '' ? $post['image'] : img('1554224155-6726b3ff858f', 2000)) ?>')"></div>
  <div class="wrap">
    <nav class="crumbs reveal" aria-label="Breadcrumb"><a href="./">Home</a> / <a href="blog.php">Blog</a></nav>
    <h1 class="reveal post-title"><?= h($post['title']) ?></h1>
    <p class="reveal post-meta"><?= fmt_date($post['created']) ?> · <?= reading_time($post['body']) ?> min read · Ensoar Pvt. Ltd.</p>
  </div>
</section>
<article class="post">
  <div class="wrap post-wrap">
    <?php if ($post['image'] !== ''): ?><figure class="post-cover reveal z"><img src="<?= h($post['image']) ?>" alt=""></figure><?php endif; ?>
    <div class="post-body reveal"><?= rich_text($post['body']) ?></div>
    <div class="post-foot">
      <a href="blog.php" class="more"><span style="transform:rotate(180deg);display:inline-flex"><?= icon('arrow') ?></span> All articles</a>
      <div class="share">
        <span>Share</span>
        <?php foreach ($shares as [$label, $href]): ?><a href="<?= h($href) ?>" target="_blank" rel="noopener"><?= h($label) ?></a><?php endforeach; ?>
        <button type="button" data-copy="<?= h($share_url) ?>">Copy link</button>
      </div>
    </div>
  </div>
</article>
<?php if ($related): ?>
<section class="bg-soft">
  <div class="wrap">
    <div class="sec-head reveal"><span class="eyebrow">Keep reading</span><h2>Related articles</h2></div>
    <div class="blog-grid" data-stagger><?php foreach ($related as $r) echo blog_card($r); ?></div>
  </div>
</section>
<?php endif; ?>
<script type="application/ld+json"><?= json_encode(['@context' => 'https://schema.org', '@type' => 'BlogPosting', 'headline' => $post['title'], 'datePublished' => date('c', $post['created']), 'dateModified' => date('c', $post['updated'] ?? $post['created']), 'image' => $og_image ?: SITE_URL . '/img/logo.png', 'author' => ['@type' => 'Organization', 'name' => SITE_NAME], 'publisher' => ['@type' => 'Organization', 'name' => SITE_NAME, 'logo' => ['@type' => 'ImageObject', 'url' => SITE_URL . '/img/logo.png']], 'mainEntityOfPage' => $share_url], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?></script>
<?php else: ?>
<?php page_hero(isset($_GET['p']) ? 'Post not found' : 'Ensoar Blog', 'Car loan tips, EMI guides, documentation checklists and auto finance news.', '1554224155-6726b3ff858f', 'Blog'); ?>
<section class="bg-soft">
  <div class="wrap">
<?php if (!$posts): ?>
    <div class="sec-head reveal"><h2><?= isset($_GET['p']) ? 'That post could not be found' : 'New articles are on their way' ?></h2><p>Please check back soon.</p></div>
<?php else: ?>
    <div class="blog-grid" data-stagger><?php foreach ($posts as $i => $p) echo blog_card($p, $i === 0); ?></div>
<?php endif; ?>
  </div>
</section>
<?php endif; ?>
<?php require 'includes/footer.php'; ?>
