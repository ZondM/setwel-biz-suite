<?php
/* Product changes made in the admin panel. Every changed file is backed up first (md-data/backups). */
if (!defined('MD_APP')) { http_response_code(404); exit; }
require_once __DIR__ . '/core.php';

function md_extra() { return md_json_read(MD_ROOT . '/data/product-extra.json', []); }
function md_extra_save(array $x) { md_json_write(MD_ROOT . '/data/product-extra.json', $x); }
function md_search_index() { return md_json_read(MD_ROOT . '/data/search.json', []); }

function md_categories() {
    $out = [];
    foreach (md_catalogue()['data']['categories'] as $c) $out[$c['code']] = $c;
    return $out;
}

/* Everything the admin needs to show/edit one product. */
function md_admin_product($slug) {
    $cat = md_catalogue()['data'];
    $feat = null;
    foreach ($cat['products'] as $i => $p) if ($p['slug'] === $slug) $feat = $i;
    $code = md_slug_index()[$slug] ?? null;
    $row = null; $pos = null;
    if ($code) foreach (md_json_read(md_list_path($code), []) as $i => $r) if ($r[0] === $slug) { $row = $r; $pos = $i; break; }
    if ($row === null && $feat === null) return null;
    $fp = $feat !== null ? $cat['products'][$feat] : null;
    $x = md_extra()[$slug] ?? [];
    $o = $fp ? $fp['options'][0] : null;
    return [
        'slug' => $slug, 'code' => $code, 'pos' => $pos, 'featured' => $feat,
        'name' => $row ? $row[1] : $fp['name'],
        'price' => $row ? $row[2] : ($o['price'] ?? null),
        'out' => $row ? (($row[3] ?? '') === 'out') : (($o['stock'] ?? '') === 'out'),
        'photo' => $x['photos'][0] ?? ($row ? $row[4] : ($fp['thumb'] ?? '')),
        'description' => $x['description'] ?? ($fp['description'] ?? ''),
        'sub' => $row ? ($row[5] ?? '') : '',
        'has_page' => is_file(MD_ROOT . '/product/' . $slug . '/index.html'),
    ];
}

function md_admin_search($q, $limit = 60) {
    $q = mb_strtolower(trim($q)); $res = [];
    if ($q === '') return [];
    $words = preg_split('/\s+/', $q);
    $lists = [];
    foreach (md_search_index() as $e) {
        $n = mb_strtolower($e[0]); $ok = true;
        foreach ($words as $w) if (mb_strpos($n, $w) === false) { $ok = false; break; }
        if (!$ok) continue;
        if (!isset($lists[$e[1]])) $lists[$e[1]] = md_json_read(md_list_path($e[1]), []);
        $r = $lists[$e[1]][$e[2]] ?? null;
        if ($r) $res[] = ['slug' => $r[0], 'name' => $r[1], 'price' => $r[2], 'out' => ($r[3] ?? '') === 'out', 'photo' => $r[4] ?? ''];
        if (count($res) >= $limit) break;
    }
    return $res;
}

/* Save edits: name, price (null = price on request), out of stock, description, photo URL. */
function md_product_update($slug, array $f) {
    md_lock();
    $p = md_admin_product($slug);
    if (!$p) throw new RuntimeException('Product not found.');
    $name = $f['name']; $price = $f['price']; $out = !empty($f['out']);
    if ($p['code'] !== null) {
        $path = md_list_path($p['code']); $rows = md_json_read($path, []);
        $r = &$rows[$p['pos']];
        $r[1] = $name; $r[2] = $price; $r[3] = $out ? 'out' : '';
        if (!empty($f['photo'])) $r[4] = $f['photo'];
        unset($r);
        md_json_write($path, $rows);
        if ($name !== $p['name']) {
            $s = md_search_index();
            foreach ($s as &$e) if ($e[1] === $p['code'] && $e[2] === $p['pos']) $e[0] = $name;
            unset($e);
            md_json_write(MD_ROOT . '/data/search.json', $s);
        }
    }
    $cat = md_catalogue()['data'];
    if ($p['featured'] !== null) {
        $fp = &$cat['products'][$p['featured']];
        $fp['name'] = $name;
        foreach ($fp['options'] as &$o) { $o['price'] = $price; $o['stock'] = $out ? 'out' : ''; } unset($o);
        if (!empty($f['photo'])) { $fp['thumb'] = $f['photo']; $fp['photos'] = [$f['photo']]; }
        if (isset($f['description'])) $fp['description'] = $f['description'];
        unset($fp);
    }
    $x = md_extra();
    $e = $x[$slug] ?? [];
    if (isset($f['description'])) $e['description'] = $f['description'];
    if (!empty($f['photo'])) $e['photos'] = [$f['photo']];
    $e['name'] = $name;
    $x[$slug] = $e;
    md_extra_save($x);
    md_catalogue_save($cat);   // new data version: browsers fetch the changes straight away
}

function md_slugify($s) {
    $s = strtolower(trim(preg_replace('/[^A-Za-z0-9]+/', '-', iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $s)), '-'));
    return substr($s ?: 'product', 0, 90);
}

/* Change "N products" counts in catalogue.js and on category tiles. */
function md_adjust_counts(array &$cat, array $codes, $delta) {
    $slugs = [];
    foreach ($cat['categories'] as &$c) {
        if (in_array($c['code'], $codes, true)) { $old = (int)$c['count']; $c['count'] = max(0, $old + $delta); $slugs[$c['slug']] = [$old, $c['count']]; }
    }
    unset($c);
    $files = array_merge([MD_ROOT . '/index.html'], glob(MD_ROOT . '/shop/*/index.html') ?: [], [MD_ROOT . '/shop/index.html']);
    foreach ($files as $fpath) {
        if (!is_file($fpath)) continue;
        $h = file_get_contents($fpath); $h0 = $h;
        foreach ($slugs as $slug => $ab) {
            $h = preg_replace('#(href="/shop/' . preg_quote($slug, '#') . '/"[^>]*>(?:(?!</a>).)*?ctile__n">)' . $ab[0] . ' products#s', '${1}' . $ab[1] . ' products', $h);
        }
        if ($h !== $h0) md_write($fpath, $h);
    }
}

function md_product_add($subCode, array $f) {
    md_lock();
    $cats = md_categories();
    if (!isset($cats[$subCode])) throw new RuntimeException('Choose a category.');
    $parts = explode('-', $subCode);
    if (count($parts) < 2) throw new RuntimeException('Choose a sub-category, not a main group.');
    $l1 = $parts[0] . '-' . $parts[1];
    $idx = md_slug_index();
    $base = md_slugify($f['name']); $slug = $base; $n = 2;
    while (isset($idx[$slug]) || is_dir(MD_ROOT . '/product/' . $slug)) $slug = $base . '-' . $n++;
    $path = md_list_path($l1);
    $rows = md_json_read($path, []);
    $rows[] = [$slug, $f['name'], $f['price'], !empty($f['out']) ? 'out' : '', $f['photo'] ?? '', count($parts) > 2 ? $subCode : $l1];
    md_json_write($path, $rows);
    $s = md_search_index(); $s[] = [$f['name'], $l1, count($rows) - 1]; md_json_write(MD_ROOT . '/data/search.json', $s);
    $idx[$slug] = $l1; md_json_write(MD_ROOT . '/data/slug-index.json', $idx, false);
    $x = md_extra(); $x[$slug] = ['name' => $f['name'], 'description' => $f['description'] ?? '', 'photos' => !empty($f['photo']) ? [$f['photo']] : []]; md_extra_save($x);
    // product page
    $cat = md_catalogue()['data'];
    $pdata = ['slug' => $slug, 'name' => $f['name'], 'sku' => '', 'category' => $cats[$subCode]['slug'], 'description' => $f['description'] ?? '',
              'photos' => !empty($f['photo']) ? [$f['photo']] : [], 'thumb' => $f['photo'] ?? '', 'url' => '/product/' . $slug . '/', 'pack' => 0, 'specs' => [], 'bulk' => [],
              'options' => [['label' => 'Standard', 'price' => $f['price'], 'stock' => !empty($f['out']) ? 'out' : '']]];
    $tpl = file_get_contents(__DIR__ . '/product-template.html');
    $desc = mb_substr(trim(preg_replace('/\s+/', ' ', ($f['description'] ?? '') ?: ('Buy ' . $f['name'] . ' online. Next-day delivery in Cape Town, courier nationwide.'))), 0, 155);
    $page = str_replace(['{{TITLE}}', '{{DESC}}', '{{SLUG}}', '{{PDATA}}'],
        [md_e($f['name']), md_e($desc), $slug, str_replace('</', '<\/', json_encode($pdata, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES))], $tpl);
    @mkdir(MD_ROOT . '/product/' . $slug, 0755, true);
    md_write(MD_ROOT . '/product/' . $slug . '/index.html', $page);
    // sitemap
    $sm = MD_ROOT . '/sitemap.xml';
    if (is_file($sm)) {
        $c = md_config() ?: []; $base = rtrim($c['site_url'] ?? 'https://michealsdynamics.co.za', '/');
        md_write($sm, str_replace('</urlset>', '  <url><loc>' . $base . '/product/' . $slug . '/</loc></url>' . "\n</urlset>", file_get_contents($sm)));
    }
    md_adjust_counts($cat, array_unique([$parts[0], $l1, $subCode]), +1);
    md_catalogue_save($cat);
    return $slug;
}

function md_product_remove($slug) {
    md_lock();
    $p = md_admin_product($slug);
    if (!$p) throw new RuntimeException('Product not found.');
    $cat = md_catalogue()['data'];
    if ($p['code'] !== null) {
        $path = md_list_path($p['code']); $rows = md_json_read($path, []);
        array_splice($rows, $p['pos'], 1);
        md_json_write($path, $rows);
        $s = [];
        foreach (md_search_index() as $e) {
            if ($e[1] === $p['code']) { if ($e[2] === $p['pos']) continue; if ($e[2] > $p['pos']) $e[2]--; }
            $s[] = $e;
        }
        md_json_write(MD_ROOT . '/data/search.json', $s);
        $idx = md_slug_index(); unset($idx[$slug]); md_json_write(MD_ROOT . '/data/slug-index.json', $idx, false);
        $parts = explode('-', $p['code']);
        md_adjust_counts($cat, array_values(array_unique(array_filter([$parts[0], $p['code'], $p['sub']]))), -1);
    }
    if ($p['featured'] !== null) { array_splice($cat['products'], $p['featured'], 1); }
    $x = md_extra(); unset($x[$slug]); md_extra_save($x);
    $sm = MD_ROOT . '/sitemap.xml';
    if (is_file($sm)) md_write($sm, preg_replace('#\s*<url>\s*<loc>[^<]*/product/' . preg_quote($slug, '#') . '/</loc>.*?</url>#s', '', file_get_contents($sm)));
    if (is_dir(MD_ROOT . '/product/' . $slug)) @rename(MD_ROOT . '/product/' . $slug, md_dir('removed-products') . '/' . $slug . '-' . date('YmdHis'));
    md_catalogue_save($cat);
}

/* Web address of a stored photo (a file name in /images/products, or a full https:// link). */
function md_photo_url($f) { return $f === '' || $f === null ? '' : (preg_match('#^https?://#', $f) ? $f : '/images/products/' . rawurlencode($f)); }

/* Save an uploaded photo (JPG/PNG/WebP), resized to max 1200px. Returns its file name. */
function md_save_photo(array $file, $slug) {
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) return null;
    if ($file['error'] !== UPLOAD_ERR_OK) throw new RuntimeException('Photo upload failed (it may be too large; max 8 MB).');
    if ($file['size'] > 8 * 1024 * 1024) throw new RuntimeException('Photo is too large (max 8 MB).');
    $info = @getimagesize($file['tmp_name']);
    $types = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp'];
    if (!$info || !isset($types[$info[2]])) throw new RuntimeException('Photo must be a JPG, PNG or WebP image.');
    $dir = MD_ROOT . '/images/products';
    if (!is_dir($dir)) @mkdir($dir, 0755, true);
    $name = md_slugify($slug) . '-' . substr(bin2hex(random_bytes(4)), 0, 6);
    if (function_exists('imagecreatefromstring')) {
        $img = @imagecreatefromstring(file_get_contents($file['tmp_name']));
        if ($img) {
            $w = imagesx($img); $h = imagesy($img); $max = 1200;
            $scale = min(1, $max / max($w, $h));
            $nw = max(1, (int)round($w * $scale)); $nh = max(1, (int)round($h * $scale));
            $out = imagecreatetruecolor($nw, $nh);
            imagefill($out, 0, 0, imagecolorallocate($out, 255, 255, 255));   // white background for transparent PNGs
            imagecopyresampled($out, $img, 0, 0, 0, 0, $nw, $nh, $w, $h);
            imagejpeg($out, $dir . '/' . $name . '.jpg', 85);
            imagedestroy($img); imagedestroy($out);
            return $name . '.jpg';
        }
    }
    $dest = $dir . '/' . $name . '.' . $types[$info[2]];
    if (!move_uploaded_file($file['tmp_name'], $dest) && !rename($file['tmp_name'], $dest)) throw new RuntimeException('Could not save the photo.');
    return $name . '.' . $types[$info[2]];
}
