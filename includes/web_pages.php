<?php

function ensure_web_pages(PDO $pdo): void {
    $pdo->exec("CREATE TABLE IF NOT EXISTS website_pages (
        page_id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        slug VARCHAR(120) NOT NULL UNIQUE,
        name VARCHAR(180) NOT NULL,
        heading VARCHAR(255) NOT NULL,
        subtitle VARCHAR(255) NOT NULL,
        content MEDIUMTEXT NOT NULL,
        hero_title VARCHAR(255) NOT NULL,
        hero_text VARCHAR(500) NOT NULL,
        hero_image VARCHAR(1000) NOT NULL,
        seo_title VARCHAR(180) NOT NULL,
        seo_description VARCHAR(320) NOT NULL,
        page_type ENUM('page','landing') NOT NULL DEFAULT 'page',
        access_level ENUM('public','members') NOT NULL DEFAULT 'public',
        status ENUM('draft','published') NOT NULL DEFAULT 'draft',
        updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
}

function web_page_values(): array {
    return [
        'slug'=>'', 'name'=>'', 'heading'=>'', 'subtitle'=>'', 'content'=>'',
        'hero_title'=>'', 'hero_text'=>'', 'hero_image'=>'', 'seo_title'=>'', 'seo_description'=>'',
        'page_type'=>'page', 'access_level'=>'public', 'status'=>'draft',
    ];
}

function web_page_clone_draft(PDO $pdo, array $source): int {
    $defaults = web_page_values();
    $values = array_replace($defaults, array_intersect_key($source, $defaults));
    $values['name'] = mb_substr($values['name'], 0, 175) . ' Copy';
    $values['status'] = 'draft';
    $columns = array_keys($values);
    $assignments = implode(', ', array_map(static fn(string $key): string => $key . '=:' . $key, $columns));
    $insert = $pdo->prepare("INSERT INTO website_pages SET $assignments");
    for ($copy = 1; ; $copy++) {
        $suffix = $copy === 1 ? '-copy' : '-copy-' . $copy;
        $values['slug'] = rtrim(substr($source['slug'], 0, 120 - strlen($suffix)), '-') . $suffix;
        if (file_exists(__DIR__ . '/../website/' . $values['slug'])) continue;
        try {
            $insert->execute($values);
            return (int)$pdo->lastInsertId();
        } catch (PDOException $exception) {
            if ((int)($exception->errorInfo[1] ?? 0) !== 1062) throw $exception;
        }
    }
}

function web_page_builtins(): array {
    return [
        'home' => ['name'=>'Homepage', 'file'=>'index.php', 'icon'=>'home'],
        'login' => ['name'=>'Login Page', 'file'=>'member-login.php', 'icon'=>'sign-in'],
        'pricing' => ['name'=>'Pricing Page', 'file'=>'membership-plans.php', 'icon'=>'tags'],
        'about' => ['name'=>'About Page', 'file'=>'how-it-works.php', 'icon'=>'info-circle'],
    ];
}

function web_page_builtin_record(PDO $pdo, string $key): ?array {
    if (!isset(web_page_builtins()[$key]) || !tableExists($pdo, 'website_pages')) return null;
    $query = $pdo->prepare('SELECT * FROM website_pages WHERE slug=?');
    $query->execute(['mjd-builtin-' . $key]);
    return $query->fetch() ?: null;
}

function web_page_render_body(string $html): string {
    return preg_replace_callback('/<[^>]+>(*SKIP)(*F)|\[(?:form|menu|widget|sidebar)=[^\]\r\n]+\]/',
        static fn(array $match): string => do_shortcodes(html_entity_decode($match[0], ENT_QUOTES, 'UTF-8')),
        web_page_clean_html($html));
}

function web_page_url(string $slug): string {
    global $config;
    return rtrim($config['base_url'], '/') . '/website/' . rawurlencode($slug);
}

function web_page_safe_url(string $url, bool $link = false): bool {
    if ($url === '' || preg_match('/[\x00-\x20\x7f\\\\]/', $url) || str_starts_with($url, '//')) return false;
    if (preg_match('/^([a-z][a-z0-9+.-]*):/i', $url, $match)) {
        $schemes = $link ? ['http', 'https', 'mailto', 'tel'] : ['http', 'https'];
        return in_array(strtolower($match[1]), $schemes, true);
    }
    return !str_contains(explode('/', explode('?', explode('#', $url, 2)[0], 2)[0], 2)[0], ':');
}

function web_page_clean_html(string $html): string {
    $document = new DOMDocument();
    $document->loadHTML('<!doctype html><html><head><meta charset="UTF-8"></head><body>' . $html . '</body></html>', LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
    $body = $document->getElementsByTagName('body')->item(0);
    if (!$body) return '';
    $allowed = explode(' ', 'a b blockquote br code div em figcaption figure h2 h3 h4 h5 hr i img li ol p pre s section small source span strong table tbody td th thead tr u ul video');
    $clean = function (DOMNode $parent) use (&$clean, $allowed): void {
        foreach (iterator_to_array($parent->childNodes) as $child) {
            if ($child instanceof DOMText) continue;
            if (!$child instanceof DOMElement || in_array($child->tagName, ['script','style','iframe','object','embed','template','svg','math'], true)) {
                $parent->removeChild($child);
                continue;
            }
            $tag = $child->tagName;
            $clean($child);
            if (!in_array($tag, $allowed, true)) {
                while ($child->firstChild) $parent->insertBefore($child->firstChild, $child);
                $parent->removeChild($child);
                continue;
            }
            foreach (iterator_to_array($child->attributes) as $attribute) {
                $name = $attribute->name;
                $value = $attribute->value;
                $keep = ($name === 'class' && preg_match('/^(?:wp-[a-z0-9-]+)(?: wp-[a-z0-9-]+)*$/D', $value))
                    || ($tag === 'a' && $name === 'href' && web_page_safe_url($value, true))
                    || (in_array($tag, ['img','video','source'], true) && $name === 'src' && web_page_safe_url($value))
                    || ($tag === 'img' && $name === 'alt')
                    || ($tag === 'video' && $name === 'controls');
                if (!$keep) $child->removeAttributeNode($attribute);
            }
        }
    };
    $clean($body);
    $result = '';
    foreach ($body->childNodes as $child) $result .= $document->saveHTML($child);
    return $result;
}
