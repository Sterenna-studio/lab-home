<?php
/**
 * Accueil de lab.sterenna.fr — liste automatiquement les sous-dossiers du Lab.
 *
 * Chaque sous-dossier du dossier courant qui contient un index (html/htm/php)
 * devient une carte. Titre et description sont lus dans le <title> et le
 * <meta name="description"> de son index, à défaut dans le premier paragraphe
 * de son README. lab-catalog.json corrige ou complète (titre, icône, ordre,
 * lien externe, masquage). Un dossier nouveau apparaît donc tout seul.
 *
 * Variables d'environnement (essais en ligne de commande uniquement) :
 *   LAB_ROOT          dossier à scanner (défaut : le dossier de ce fichier)
 *   LAB_CATALOG_JSON  contenu du catalogue (défaut : lab-catalog.json ici)
 * Variante JSON : index.php?format=json
 */

const LAB_INDEX_FILES = ['index.html', 'index.htm', 'index.php'];
const LAB_README_FILES = ['README.md', 'readme.md', 'README.txt'];
const LAB_PEEK_BYTES = 16384;

function lab_clean($text, $max = 160)
{
    $text = html_entity_decode(strip_tags((string) $text), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $text = trim(preg_replace('/\s+/u', ' ', $text));
    if (function_exists('mb_strlen') && mb_strlen($text, 'UTF-8') > $max) {
        $text = rtrim(mb_substr($text, 0, $max - 1, 'UTF-8')) . '…';
    }
    return $text;
}

function lab_peek($path)
{
    $handle = @fopen($path, 'rb');
    if (!$handle) {
        return '';
    }
    $data = (string) fread($handle, LAB_PEEK_BYTES);
    fclose($handle);
    if (substr($data, 0, 3) === "\xEF\xBB\xBF") {
        $data = substr($data, 3);
    }
    return function_exists('mb_check_encoding') && !mb_check_encoding($data, 'UTF-8')
        ? mb_convert_encoding($data, 'UTF-8', 'ISO-8859-1')
        : $data;
}

function lab_readme_summary($dir)
{
    foreach (LAB_README_FILES as $name) {
        if (!is_file("$dir/$name")) {
            continue;
        }
        foreach (preg_split('/\R/u', lab_peek("$dir/$name")) as $line) {
            $line = trim($line);
            if ($line === '' || $line[0] === '#' || $line[0] === '-' || $line[0] === '`' || $line[0] === '|' || preg_match('/^\d+[.)]\s/', $line)) {
                continue;
            }
            return lab_clean(preg_replace('/[*_`]/', '', $line));
        }
    }
    return '';
}

function lab_page_meta($dir)
{
    foreach (LAB_INDEX_FILES as $name) {
        if (!is_file("$dir/$name")) {
            continue;
        }
        $html = lab_peek("$dir/$name");
        $title = preg_match('~<title[^>]*>(.*?)</title>~is', $html, $m) ? lab_clean($m[1], 80) : '';
        $desc = preg_match('~<meta[^>]+name=["\']description["\'][^>]*content=["\']([^"\']*)~is', $html, $m)
            ? lab_clean($m[1]) : '';
        return ['index' => $name, 'title' => $title, 'description' => $desc];
    }
    return null;
}

function lab_load_catalog()
{
    $json = getenv('LAB_CATALOG_JSON');
    if ($json === false || $json === '') {
        $json = is_file(__DIR__ . '/lab-catalog.json') ? file_get_contents(__DIR__ . '/lab-catalog.json') : '{}';
    }
    $data = json_decode($json, true);
    return is_array($data) ? $data + ['hidden' => [], 'folders' => [], 'links' => []] : ['hidden' => [], 'folders' => [], 'links' => []];
}

/** @return array{main: array, previews: array} */
function lab_collect($root, $catalog)
{
    $hidden = array_flip($catalog['hidden']);
    $entries = [];
    foreach (scandir($root) ?: [] as $name) {
        if ($name[0] === '.' || isset($hidden[$name]) || !preg_match('/^[A-Za-z0-9._-]+$/', $name)) {
            continue;
        }
        $dir = "$root/$name";
        if (is_link($dir) || !is_dir($dir)) {
            continue;
        }
        $meta = lab_page_meta($dir);
        if ($meta === null) {
            continue; // pas d'index : pas une page (shared, assets…)
        }
        $entries[] = [
            'key' => $name,
            'url' => rawurlencode($name) . '/',
            'title' => $meta['title'] !== '' ? $meta['title'] : $name,
            'description' => $meta['description'] !== '' ? $meta['description'] : lab_readme_summary($dir),
            'external' => false,
            'modified' => (int) @filemtime($dir),
        ];
    }
    $known = array_column($entries, 'key');
    foreach ($catalog['links'] as $link) { // projets hébergés ailleurs (nitro…)
        if (empty($link['key']) || empty($link['url']) || !preg_match('~^https://~', $link['url'])
            || in_array($link['key'], $known, true)) {
            continue; // lien invalide, ou un dossier local du même nom existe déjà
        }
        $entries[] = [
            'key' => $link['key'], 'url' => $link['url'], 'title' => $link['key'],
            'description' => '', 'external' => true, 'modified' => 0,
        ];
    }

    foreach ($entries as &$entry) {
        $override = $catalog['folders'][$entry['key']] ?? [];
        if (!empty($entry['external'])) {
            foreach ($catalog['links'] as $link) {
                if (($link['key'] ?? null) === $entry['key']) {
                    $override = $link + $override;
                }
            }
        }
        foreach (['title', 'description'] as $field) {
            if (isset($override[$field]) && $override[$field] !== '') {
                $entry[$field] = (string) $override[$field];
            }
        }
        $entry['emoji'] = isset($override['emoji']) ? (string) $override['emoji'] : '🧪';
        $entry['visual'] = isset($override['visual']) && preg_match('/^[a-z0-9_-]+$/', $override['visual'])
            ? $override['visual'] : '';
        $entry['order'] = isset($override['order']) ? (int) $override['order'] : 1000;
        $entry['preview'] = isset($override['preview'])
            ? (bool) $override['preview']
            : (bool) preg_match('/(^|[-_])(preview|beta|test)([-_]|$)/i', $entry['key']);
    }
    unset($entry);

    usort($entries, function ($a, $b) {
        return [$a['order'], strtolower($a['title'])] <=> [$b['order'], strtolower($b['title'])];
    });
    return [
        'main' => array_values(array_filter($entries, function ($e) { return !$e['preview']; })),
        'previews' => array_values(array_filter($entries, function ($e) { return $e['preview']; })),
    ];
}

function lab_h($text)
{
    return htmlspecialchars((string) $text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function lab_render_cards(array $entries)
{
    foreach ($entries as $e) {
        $visual = $e['visual'] !== '' ? 'visual ' . $e['visual'] : 'visual emoji';
        $inner = $e['visual'] !== '' ? '' : lab_h($e['emoji']);
        $rel = $e['external'] ? ' rel="noopener"' : '';
        echo '      <a href="', lab_h($e['url']), '" class="card locked" data-lab="', lab_h($e['key']), '"', $rel, ">\n",
            '        <div class="', lab_h($visual), '" aria-hidden="true">', $inner, "</div>\n",
            '        <h2>', lab_h($e['title']), "</h2>\n",
            '        <p>', lab_h($e['description']), "</p>\n",
            "      </a>\n";
    }
}

$root = getenv('LAB_ROOT') ?: __DIR__;
$projects = lab_collect($root, lab_load_catalog());

if (($_GET['format'] ?? '') === 'json') {
    if (PHP_SAPI !== 'cli') {
        header('Content-Type: application/json; charset=utf-8');
    }
    echo json_encode($projects, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
    exit;
}
if (PHP_SAPI !== 'cli') {
    header('Content-Type: text/html; charset=utf-8');
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>BZH Chronicles • Lab</title>
  <link rel="stylesheet" href="lab.css">
  <link rel="stylesheet" href="lab-home.css">
  <script type="module" src="/lab/shared/lab_auth.js"></script>
</head>
<body>
  <!-- Wrapper pour tout le contenu principal -->
  <div id="main-content">
    <div class="overlay"></div>
    <header>
      <h1>BZH Chronicles <span class="glitch">Lab</span></h1>
      <p id="user-status">Chargement...</p>
      <button id="auth-btn"></button>
    </header>

    <!-- Section Leaderboard Améliorée -->
    <section id="leaderboard-section">
      <div class="leaderboard-header-controls">
        <h2>🏆 Classement des joueurs</h2>
        <button id="collapse-leaderboard" class="collapse-btn">🔼 Réduire</button>
      </div>

      <div class="leaderboard-container">
        <!-- Contrôles de tri -->
        <div class="leaderboard-sort-controls">
          <button id="sort-gold" class="sort-btn active">💰 Gold</button>
          <button id="sort-cards" class="sort-btn">📇 Cartes</button>
        </div>

        <div class="leaderboard-table-header">
          <div>Rang</div>
          <div>Joueur</div>
          <div id="value-header">Gold</div>
        </div>

        <div id="leaderboard-list" class="leaderboard-list">
          <!-- Les entrées du leaderboard seront générées ici -->
        </div>

        <button id="refresh-leaderboard" class="refresh-btn">🔄 Actualiser</button>
      </div>
    </section>

    <h2 class="lab-section-title">Projets</h2>
    <main class="grid" id="lab-grid">
<?php lab_render_cards($projects['main']); ?>

      <div id="mystery-card" class="card mystery locked">
        <div class="visual mysterious"></div>
        <div class="mystery-overlay">
          <div class="confidential-stamp">CONFIDENTIEL</div>
          <div class="classification-level">NIVEAU OMEGA</div>
          <div class="mystery-glitch">████████</div>
        </div>
        <h2 id="mystery-title">Module X</h2>
        <p id="mystery-description">Contenu expérimental en développement.</p>
        <div class="mystery-counter" id="click-counter" style="display: none;">
          <span id="click-count">0</span>/10
        </div>
      </div>
    </main>
<?php if ($projects['previews']): ?>

    <section class="lab-previews" aria-labelledby="lab-previews-title">
      <h2 id="lab-previews-title">🧪 Préversions</h2>
      <div class="grid lab-previews-grid">
<?php lab_render_cards($projects['previews']); ?>
      </div>
    </section>
<?php endif; ?>

    <footer>
      <a href="/">← Retour à Sterenna.fr</a>
    </footer>
  </div>

  <!-- CIG (Carte d'Identité Galactique) - FACE UNIQUE -->
  <div id="cig-container" class="cig-container" style="display: none;">
    <div class="cig-wrapper">
      <!-- CIG sans flèches - toutes les infos sur une seule face -->
      <div id="cig-card" class="cig-card">
        <div class="cig-face">
          <!-- En-tête -->
          <div class="cig-header">
            <div class="cig-title">CIG • STERENNA</div>
            <button id="edit-profile-btn" class="edit-btn" title="Modifier le profil">✏️</button>
          </div>

          <!-- Section profil compacte -->
          <div class="cig-profile-section">
            <div class="cig-avatar">👤</div>
            <div class="cig-profile-info">
              <h3 id="cig-username" class="cig-username">Pseudo</h3>
              <p id="cig-bio" class="cig-bio">Bio du joueur</p>
            </div>
          </div>

          <!-- Statistiques en grille -->
          <div class="cig-stats">
            <div class="stat-item">
              <span class="stat-icon">🪙</span>
              <span class="stat-label">Gold</span>
              <span id="cig-gold" class="stat-value">0</span>
            </div>
            <div class="stat-item">
              <span class="stat-icon">📦</span>
              <span class="stat-label">Packs</span>
              <span id="cig-packs" class="stat-value">0</span>
            </div>
            <div class="stat-item">
              <span class="stat-icon">📇</span>
              <span class="stat-label">Cartes</span>
              <span id="cig-cards" class="stat-value">0</span>
            </div>
            <div class="stat-item">
              <span class="stat-icon">⭐</span>
              <span class="stat-label">Rang</span>
              <span id="cig-rank" class="stat-value">-</span>
            </div>
          </div>

          <!-- Footer -->
          <div class="cig-footer">
            <div class="cig-id">GALACTIC ID</div>
            <div class="cig-qr">▣▣▣<br>▣▣▣<br>▣▣▣</div>
          </div>
        </div>
      </div>
    </div>

    <button id="close-cig" class="close-cig-btn">×</button>
  </div>

  <!-- Modal Mystérieux Voyageur -->
  <div id="traveler-modal" class="traveler-modal" style="display: none;">
    <div class="traveler-content">
      <div class="traveler-avatar">⚔️🧙‍♂️</div>
      <h2 class="traveler-name">Mystérieux Voyageur</h2>
      <div id="traveler-dialogue" class="traveler-dialogue">
        <!-- Le dialogue sera généré dynamiquement -->
      </div>
      <div id="traveler-actions" class="traveler-actions">
        <!-- Les boutons d'action seront générés dynamiquement -->
      </div>
    </div>
  </div>

  <script type="module" src="lab.js"></script>
</body>
</html>