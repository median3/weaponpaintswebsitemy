<?php
require_once 'class/config.php';
require_once 'class/database.php';
require_once 'steamauth/steamauth.php';
require_once 'class/utils.php';

$db = new DataBase();

// Загрузка данных для перчаток и агентов
function glovesFromJson(): array {
    $gloves = [];
    $lang = SKIN_LANGUAGE;
    $lang = str_replace('skins_', '', $lang);
    $file = __DIR__ . "/data/gloves_{$lang}.json";
    if (!file_exists($file)) $file = __DIR__ . "/data/gloves_en.json";
    $json = json_decode(file_get_contents($file), true);
    foreach ($json as $g) {
        $defindex = (int)$g['weapon_defindex'];
        $paint = (int)$g['paint'];
        $gloves[$defindex][$paint] = [
            'paint_name' => $g['paint_name'],
            'image_url'  => $g['image'] ?? '',
        ];
    }
    return $gloves;
}

function agentsFromJson(): array {
    $lang = SKIN_LANGUAGE;
    $lang = str_replace('skins_', '', $lang);
    $file = __DIR__ . "/data/agents_{$lang}.json";
    if (!file_exists($file)) $file = __DIR__ . "/data/agents_en.json";
    $json = json_decode(file_get_contents($file), true);
    return $json;
}

$selectedKnife  = null;
$selectedSkins  = [];
$selectedGloves = null;
$selectedAgents = null;

if (isset($_SESSION['steamid'])) {
    $steamid = $_SESSION['steamid'];

    $weapons = UtilsClass::getWeaponsFromArray();
    $skins   = UtilsClass::skinsFromJson();
    $knifes  = UtilsClass::getKnifeTypes();
    $gloves  = glovesFromJson();
    $agents  = agentsFromJson();

    $querySelected = $db->select("
        SELECT weapon_defindex, MAX(weapon_paint_id) AS weapon_paint_id,
               MAX(weapon_wear) AS weapon_wear, MAX(weapon_seed) AS weapon_seed
        FROM wp_player_skins WHERE steamid = :steamid
        GROUP BY weapon_defindex, steamid
    ", ["steamid" => $steamid]);
    $selectedSkins  = UtilsClass::getSelectedSkins($querySelected);
    $selectedKnife  = $db->select("SELECT * FROM wp_player_knife WHERE steamid = :steamid LIMIT 1", ["steamid" => $steamid]);
    $selectedGloves = $db->select("SELECT * FROM wp_player_gloves WHERE steamid = :steamid LIMIT 1", ["steamid" => $steamid]);
    $selectedAgents = $db->select("SELECT * FROM wp_player_agents WHERE steamid = :steamid LIMIT 1", ["steamid" => $steamid]);

    // Обработка POST
    if (isset($_POST['action'])) {
        $action = $_POST['action'];

        if ($action === 'set_knife' && isset($_POST['knife_name'])) {
            $knifeName = $_POST['knife_name'];
            $db->query("INSERT INTO wp_player_knife (steamid, knife, weapon_team) VALUES(:s,:k,2) ON DUPLICATE KEY UPDATE knife=:k", ["s"=>$steamid,"k"=>$knifeName]);
            $db->query("INSERT INTO wp_player_knife (steamid, knife, weapon_team) VALUES(:s,:k,3) ON DUPLICATE KEY UPDATE knife=:k", ["s"=>$steamid,"k"=>$knifeName]);
        }

        if ($action === 'set_skin' && isset($_POST['defindex'], $_POST['paint_id'])) {
            $defindex = (int)$_POST['defindex'];
            $paint_id = (int)$_POST['paint_id'];
            $wear     = isset($_POST['wear']) ? floatval($_POST['wear']) : 0.000001;
            $seed     = isset($_POST['seed']) ? intval($_POST['seed']) : 0;
            if (array_key_exists($defindex, $selectedSkins)) {
                $db->query("UPDATE wp_player_skins SET weapon_paint_id=:p, weapon_wear=:w, weapon_seed=:se WHERE steamid=:s AND weapon_defindex=:d",
                    ["s"=>$steamid,"d"=>$defindex,"p"=>$paint_id,"w"=>$wear,"se"=>$seed]);
            } else {
                $db->query("INSERT INTO wp_player_skins (steamid,weapon_defindex,weapon_paint_id,weapon_wear,weapon_seed,weapon_team) VALUES(:s,:d,:p,:w,:se,2)",
                    ["s"=>$steamid,"d"=>$defindex,"p"=>$paint_id,"w"=>$wear,"se"=>$seed]);
                $db->query("INSERT INTO wp_player_skins (steamid,weapon_defindex,weapon_paint_id,weapon_wear,weapon_seed,weapon_team) VALUES(:s,:d,:p,:w,:se,3)",
                    ["s"=>$steamid,"d"=>$defindex,"p"=>$paint_id,"w"=>$wear,"se"=>$seed]);
            }
        }

        if ($action === 'set_gloves' && isset($_POST['glove_defindex'], $_POST['glove_paint'])) {
            $gDef   = (int)$_POST['glove_defindex'];
            $gPaint = (int)$_POST['glove_paint'];
            $db->query("INSERT INTO wp_player_gloves (steamid,weapon_defindex,weapon_team) VALUES(:s,:d,2) ON DUPLICATE KEY UPDATE weapon_defindex=:d", ["s"=>$steamid,"d"=>$gDef]);
            $db->query("INSERT INTO wp_player_gloves (steamid,weapon_defindex,weapon_team) VALUES(:s,:d,3) ON DUPLICATE KEY UPDATE weapon_defindex=:d", ["s"=>$steamid,"d"=>$gDef]);
            // Сохраняем скин перчаток как обычный скин
            $db->query("INSERT INTO wp_player_skins (steamid,weapon_defindex,weapon_paint_id,weapon_wear,weapon_seed,weapon_team) VALUES(:s,:d,:p,0.000001,0,2) ON DUPLICATE KEY UPDATE weapon_paint_id=:p",
                ["s"=>$steamid,"d"=>$gDef,"p"=>$gPaint]);
            $db->query("INSERT INTO wp_player_skins (steamid,weapon_defindex,weapon_paint_id,weapon_wear,weapon_seed,weapon_team) VALUES(:s,:d,:p,0.000001,0,3) ON DUPLICATE KEY UPDATE weapon_paint_id=:p",
                ["s"=>$steamid,"d"=>$gDef,"p"=>$gPaint]);
        }

        if ($action === 'set_agent' && isset($_POST['agent_ct'], $_POST['agent_t'])) {
            $agentCT = $_POST['agent_ct'];
            $agentT  = $_POST['agent_t'];
            $db->query("INSERT INTO wp_player_agents (steamid,agent_ct,agent_t) VALUES(:s,:ct,:t) ON DUPLICATE KEY UPDATE agent_ct=:ct, agent_t=:t",
                ["s"=>$steamid,"ct"=>$agentCT,"t"=>$agentT]);
        }

        header("Location: " . $_SERVER['PHP_SELF']);
        exit;
    }
}
?>
<!DOCTYPE html>
<html lang="ru">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>CS2 Weapon Paints</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
<style>
:root {
  --bg: #0f1117;
  --bg2: #161b27;
  --bg3: #1e2536;
  --card: #1a2035;
  --card-hover: #202840;
  --border: #2a3450;
  --accent: #e8a020;
  --accent2: #f0b840;
  --text: #e8eaf0;
  --text2: #8892a4;
  --text3: #5a6478;
  --green: #2ecc71;
  --blue: #3b82f6;
  --radius: 12px;
  --shadow: 0 4px 24px rgba(0,0,0,0.4);
}
* { box-sizing: border-box; margin: 0; padding: 0; }
body { background: var(--bg); color: var(--text); font-family: 'Inter', sans-serif; min-height: 100vh; }

/* NAV */
.nav {
  background: var(--bg2);
  border-bottom: 1px solid var(--border);
  padding: 0 24px;
  display: flex;
  align-items: center;
  justify-content: space-between;
  height: 60px;
  position: sticky;
  top: 0;
  z-index: 100;
}
.nav-logo {
  font-size: 18px;
  font-weight: 700;
  color: var(--accent);
  letter-spacing: 0.5px;
  display: flex;
  align-items: center;
  gap: 8px;
}
.nav-logo span { color: var(--text); font-weight: 400; }
.nav-tabs {
  display: flex;
  gap: 4px;
}
.nav-tab {
  padding: 6px 16px;
  border-radius: 8px;
  cursor: pointer;
  font-size: 14px;
  font-weight: 500;
  color: var(--text2);
  border: none;
  background: transparent;
  transition: all 0.2s;
}
.nav-tab:hover { background: var(--bg3); color: var(--text); }
.nav-tab.active { background: var(--accent); color: #000; font-weight: 600; }
.nav-right { display: flex; align-items: center; gap: 12px; }
.steam-btn {
  background: #1b2838;
  border: 1px solid #4a90d9;
  color: #4a90d9;
  padding: 8px 18px;
  border-radius: 8px;
  font-size: 14px;
  font-weight: 600;
  cursor: pointer;
  text-decoration: none;
  transition: all 0.2s;
  display: flex;
  align-items: center;
  gap: 6px;
}
.steam-btn:hover { background: #4a90d9; color: #fff; }
.logout-btn {
  background: transparent;
  border: 1px solid var(--border);
  color: var(--text2);
  padding: 7px 14px;
  border-radius: 8px;
  font-size: 13px;
  cursor: pointer;
  text-decoration: none;
  transition: all 0.2s;
}
.logout-btn:hover { border-color: #e74c3c; color: #e74c3c; }

/* MAIN */
.main { max-width: 1400px; margin: 0 auto; padding: 24px 16px; }

/* SEARCH BAR */
.search-bar {
  display: flex;
  gap: 10px;
  margin-bottom: 20px;
  align-items: center;
  flex-wrap: wrap;
}
.search-input {
  flex: 1;
  min-width: 200px;
  background: var(--bg2);
  border: 1px solid var(--border);
  color: var(--text);
  padding: 10px 16px;
  border-radius: var(--radius);
  font-size: 14px;
  outline: none;
  transition: border-color 0.2s;
}
.search-input:focus { border-color: var(--accent); }
.search-input::placeholder { color: var(--text3); }

/* GRID */
.weapon-grid {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(180px, 1fr));
  gap: 12px;
}

/* CARD */
.weapon-card {
  background: var(--card);
  border: 1px solid var(--border);
  border-radius: var(--radius);
  overflow: hidden;
  cursor: pointer;
  transition: all 0.2s;
  position: relative;
}
.weapon-card:hover { border-color: var(--accent); transform: translateY(-2px); box-shadow: var(--shadow); background: var(--card-hover); }
.weapon-card.selected { border-color: var(--accent); }
.weapon-card.selected::after {
  content: '✓';
  position: absolute;
  top: 8px;
  right: 8px;
  background: var(--accent);
  color: #000;
  width: 20px;
  height: 20px;
  border-radius: 50%;
  font-size: 11px;
  font-weight: 700;
  display: flex;
  align-items: center;
  justify-content: center;
}
.card-img-wrap {
  background: linear-gradient(135deg, #1a2035 0%, #0f1530 100%);
  padding: 16px;
  display: flex;
  align-items: center;
  justify-content: center;
  height: 120px;
}
.card-img-wrap img {
  max-width: 100%;
  max-height: 88px;
  object-fit: contain;
  filter: drop-shadow(0 4px 8px rgba(0,0,0,0.5));
}
.card-img-wrap .no-img {
  width: 60px;
  height: 60px;
  background: var(--bg3);
  border-radius: 8px;
  display: flex;
  align-items: center;
  justify-content: center;
  color: var(--text3);
  font-size: 24px;
}
.card-info {
  padding: 10px 12px;
  border-top: 1px solid var(--border);
}
.card-weapon { font-size: 10px; color: var(--text3); text-transform: uppercase; letter-spacing: 0.5px; margin-bottom: 3px; }
.card-name { font-size: 12px; font-weight: 600; color: var(--text); line-height: 1.3; }

/* SECTION HEADER */
.section-header {
  display: flex;
  align-items: center;
  gap: 12px;
  margin-bottom: 16px;
  padding-bottom: 12px;
  border-bottom: 1px solid var(--border);
}
.section-title { font-size: 18px; font-weight: 700; color: var(--text); }
.section-count { font-size: 13px; color: var(--text3); background: var(--bg3); padding: 2px 10px; border-radius: 20px; }
.section-selected {
  margin-left: auto;
  font-size: 13px;
  color: var(--accent);
  font-weight: 600;
}

/* TAB CONTENT */
.tab-content { display: none; }
.tab-content.active { display: block; }

/* SELECTED PANEL */
.selected-panel {
  background: var(--bg2);
  border: 1px solid var(--border);
  border-radius: var(--radius);
  padding: 16px 20px;
  margin-bottom: 20px;
  display: flex;
  align-items: center;
  gap: 20px;
  flex-wrap: wrap;
}
.selected-panel-title { font-size: 13px; color: var(--text3); margin-bottom: 4px; }
.selected-panel-value { font-size: 15px; font-weight: 600; color: var(--accent); }
.selected-panel-img { height: 60px; object-fit: contain; filter: drop-shadow(0 2px 6px rgba(0,0,0,0.5)); }

/* MODAL */
.modal-overlay {
  display: none;
  position: fixed;
  inset: 0;
  background: rgba(0,0,0,0.7);
  z-index: 1000;
  align-items: center;
  justify-content: center;
}
.modal-overlay.open { display: flex; }
.modal-box {
  background: var(--bg2);
  border: 1px solid var(--border);
  border-radius: 16px;
  width: 480px;
  max-width: 95vw;
  max-height: 90vh;
  overflow-y: auto;
  box-shadow: 0 20px 60px rgba(0,0,0,0.6);
}
.modal-header {
  padding: 20px 24px 16px;
  border-bottom: 1px solid var(--border);
  display: flex;
  align-items: center;
  justify-content: space-between;
}
.modal-title { font-size: 16px; font-weight: 700; }
.modal-close {
  background: none;
  border: none;
  color: var(--text3);
  font-size: 20px;
  cursor: pointer;
  padding: 4px;
  line-height: 1;
  transition: color 0.2s;
}
.modal-close:hover { color: var(--text); }
.modal-body { padding: 20px 24px; }
.modal-skin-preview {
  background: linear-gradient(135deg, #1a2035, #0f1530);
  border-radius: 12px;
  padding: 20px;
  display: flex;
  align-items: center;
  justify-content: center;
  margin-bottom: 20px;
  height: 140px;
}
.modal-skin-preview img { max-height: 100px; max-width: 100%; object-fit: contain; filter: drop-shadow(0 4px 12px rgba(0,0,0,0.5)); }
.modal-skin-name { font-size: 16px; font-weight: 700; margin-bottom: 16px; text-align: center; }
.form-label { font-size: 12px; color: var(--text3); margin-bottom: 6px; display: block; font-weight: 500; text-transform: uppercase; letter-spacing: 0.5px; }
.form-select, .form-input {
  width: 100%;
  background: var(--bg3);
  border: 1px solid var(--border);
  color: var(--text);
  padding: 10px 12px;
  border-radius: 8px;
  font-size: 14px;
  outline: none;
  transition: border-color 0.2s;
  margin-bottom: 14px;
  font-family: inherit;
}
.form-select:focus, .form-input:focus { border-color: var(--accent); }
.form-row { display: grid; grid-template-columns: 1fr 1fr; gap: 12px; }
.btn-primary {
  width: 100%;
  background: var(--accent);
  border: none;
  color: #000;
  padding: 12px;
  border-radius: 8px;
  font-size: 14px;
  font-weight: 700;
  cursor: pointer;
  transition: background 0.2s;
  font-family: inherit;
}
.btn-primary:hover { background: var(--accent2); }

/* SKIN SELECTOR MODAL */
.skin-list { max-height: 400px; overflow-y: auto; }
.skin-list-item {
  display: flex;
  align-items: center;
  gap: 12px;
  padding: 10px 12px;
  border-radius: 8px;
  cursor: pointer;
  transition: background 0.15s;
}
.skin-list-item:hover { background: var(--bg3); }
.skin-list-item.active { background: rgba(232,160,32,0.15); }
.skin-list-item img { width: 56px; height: 40px; object-fit: contain; }
.skin-list-item .no-img-sm { width: 56px; height: 40px; background: var(--bg3); border-radius: 6px; }
.skin-list-name { font-size: 13px; font-weight: 500; }

/* WEAR BAR */
.wear-bar-wrap { margin-bottom: 14px; }
.wear-bar { height: 6px; border-radius: 3px; background: linear-gradient(to right, #27ae60, #f1c40f, #e67e22, #e74c3c); position: relative; margin: 8px 0; }
.wear-bar input[type=range] {
  position: absolute;
  width: 100%;
  top: -5px;
  left: 0;
  opacity: 0;
  cursor: pointer;
  height: 16px;
  margin: 0;
}
.wear-thumb {
  position: absolute;
  top: -4px;
  width: 14px;
  height: 14px;
  background: #fff;
  border-radius: 50%;
  box-shadow: 0 2px 6px rgba(0,0,0,0.4);
  pointer-events: none;
  transform: translateX(-50%);
}

/* LOGIN PAGE */
.login-page {
  min-height: 100vh;
  display: flex;
  flex-direction: column;
  align-items: center;
  justify-content: center;
  text-align: center;
  padding: 24px;
}
.login-logo {
  font-size: 42px;
  font-weight: 800;
  color: var(--accent);
  margin-bottom: 8px;
  letter-spacing: -1px;
}
.login-logo span { color: var(--text); }
.login-sub { color: var(--text2); font-size: 16px; margin-bottom: 36px; }
.login-card {
  background: var(--bg2);
  border: 1px solid var(--border);
  border-radius: 20px;
  padding: 40px;
  max-width: 400px;
  width: 100%;
}
.login-card h2 { font-size: 22px; font-weight: 700; margin-bottom: 8px; }
.login-card p { color: var(--text2); font-size: 14px; margin-bottom: 28px; line-height: 1.6; }
.steam-login-btn {
  display: inline-flex;
  align-items: center;
  gap: 10px;
  background: #1b2838;
  border: 2px solid #4a90d9;
  color: #fff;
  padding: 14px 28px;
  border-radius: 12px;
  font-size: 16px;
  font-weight: 700;
  text-decoration: none;
  transition: all 0.2s;
  cursor: pointer;
}
.steam-login-btn:hover { background: #4a90d9; transform: translateY(-1px); box-shadow: 0 8px 24px rgba(74,144,217,0.3); }

/* SCROLLBAR */
::-webkit-scrollbar { width: 6px; height: 6px; }
::-webkit-scrollbar-track { background: var(--bg2); }
::-webkit-scrollbar-thumb { background: var(--border); border-radius: 3px; }
::-webkit-scrollbar-thumb:hover { background: var(--text3); }

/* NO RESULTS */
.no-results { text-align: center; padding: 60px 20px; color: var(--text3); }
.no-results-icon { font-size: 48px; margin-bottom: 12px; }
.no-results-text { font-size: 16px; }

@media (max-width: 600px) {
  .weapon-grid { grid-template-columns: repeat(auto-fill, minmax(140px, 1fr)); }
  .nav-tabs { display: none; }
}
</style>
</head>
<body>

<?php if (!isset($_SESSION['steamid'])): ?>
<!-- LOGIN PAGE -->
<div class="login-page">
  <div class="login-logo">CS2<span>Skins</span></div>
  <div class="login-sub">Выбери скины для своего сервера</div>
  <div class="login-card">
    <h2>Добро пожаловать</h2>
    <p>Войди через Steam чтобы настроить свои скины на оружие, ножи, перчатки и агентов</p>
    <?php loginbutton("rectangle"); ?>
  </div>
</div>

<?php else:
// Найдём текущий нож
$actualKnife = $knifes[0] ?? ['paint_name'=>'Default', 'weapon_name'=>'weapon_knife', 'image_url'=>''];
if ($selectedKnife) {
    foreach ($knifes as $k) {
        if ($selectedKnife[0]['knife'] == $k['weapon_name']) { $actualKnife = $k; break; }
    }
}
// Текущие перчатки
$currentGloveDefindex = $selectedGloves ? (int)$selectedGloves[0]['weapon_defindex'] : 0;
$currentGlovePaint    = isset($selectedSkins[$currentGloveDefindex]) ? (int)$selectedSkins[$currentGloveDefindex]['weapon_paint_id'] : 0;
// Текущие агенты
$currentAgentCT = $selectedAgents ? ($selectedAgents[0]['agent_ct'] ?? '') : '';
$currentAgentT  = $selectedAgents ? ($selectedAgents[0]['agent_t']  ?? '') : '';
?>

<!-- NAV -->
<nav class="nav">
  <div class="nav-logo">⚡ CS2<span>Skins</span></div>
  <div class="nav-tabs">
    <button class="nav-tab active" onclick="switchTab('skins',this)">🔫 Скины</button>
    <button class="nav-tab" onclick="switchTab('knives',this)">🔪 Ножи</button>
    <button class="nav-tab" onclick="switchTab('gloves',this)">🧤 Перчатки</button>
    <button class="nav-tab" onclick="switchTab('agents',this)">🧍 Агенты</button>
  </div>
  <div class="nav-right">
    <a href="?logout" class="logout-btn">Выйти</a>
  </div>
</nav>

<div class="main">

<!-- ==================== SKINS TAB ==================== -->
<div id="tab-skins" class="tab-content active">
  <div class="search-bar">
    <input type="text" class="search-input" id="search-skins" placeholder="🔍 Поиск оружия..." oninput="filterCards('skins-grid', this.value)">
  </div>

  <div class="section-header">
    <div class="section-title">Скины на оружие</div>
    <div class="section-count" id="skins-count"><?= count($weapons) ?> оружий</div>
  </div>

  <div class="weapon-grid" id="skins-grid">
    <?php foreach ($weapons as $defindex => $default):
      // Пропускаем ножи
      if (in_array($defindex, [500,503,505,506,507,508,509,512,514,515,516,517,518,519,520,521,522,523,525,526])) continue;
      // Пропускаем перчатки
      if (in_array($defindex, [5027,5028,5029,5030,5031,5032,5033,5034,5035])) continue;

      $hasSkin = array_key_exists($defindex, $selectedSkins);
      $currentPaint = $hasSkin ? $selectedSkins[$defindex]['weapon_paint_id'] : 0;
      $currentWear  = $hasSkin ? $selectedSkins[$defindex]['weapon_wear'] : 0.000001;
      $currentSeed  = $hasSkin ? $selectedSkins[$defindex]['weapon_seed'] : 0;
      $paintInfo    = $hasSkin && isset($skins[$defindex][$currentPaint]) ? $skins[$defindex][$currentPaint] : $default;
      $weaponLabel  = explode("|", $paintInfo['paint_name'])[0];
    ?>
    <div class="weapon-card <?= $hasSkin ? 'selected' : '' ?>"
         data-name="<?= htmlspecialchars(strtolower($paintInfo['paint_name'])) ?>"
         onclick="openSkinModal(<?= $defindex ?>, <?= $currentPaint ?>, <?= $currentWear ?>, <?= $currentSeed ?>)">
      <div class="card-img-wrap">
        <?php if ($paintInfo['image_url']): ?>
          <img src="<?= htmlspecialchars($paintInfo['image_url']) ?>" loading="lazy" alt="">
        <?php else: ?>
          <div class="no-img">🔫</div>
        <?php endif; ?>
      </div>
      <div class="card-info">
        <div class="card-weapon"><?= htmlspecialchars($weaponLabel) ?></div>
        <div class="card-name"><?= htmlspecialchars($paintInfo['paint_name']) ?></div>
      </div>
    </div>
    <?php endforeach; ?>
  </div>
</div>

<!-- ==================== KNIVES TAB ==================== -->
<div id="tab-knives" class="tab-content">
  <div class="selected-panel">
    <div>
      <div class="selected-panel-title">Текущий нож</div>
      <div class="selected-panel-value"><?= htmlspecialchars($actualKnife['paint_name']) ?></div>
    </div>
    <?php if ($actualKnife['image_url']): ?>
      <img src="<?= htmlspecialchars($actualKnife['image_url']) ?>" class="selected-panel-img" alt="">
    <?php endif; ?>
  </div>

  <div class="search-bar">
    <input type="text" class="search-input" id="search-knives" placeholder="🔍 Поиск ножа..." oninput="filterCards('knives-grid', this.value)">
  </div>

  <div class="section-header">
    <div class="section-title">Тип ножа</div>
    <div class="section-count"><?= count($knifes) ?> ножей</div>
  </div>

  <div class="weapon-grid" id="knives-grid">
    <?php foreach ($knifes as $kIdx => $knife): ?>
    <form method="POST" style="display:contents;">
      <input type="hidden" name="action" value="set_knife">
      <input type="hidden" name="knife_name" value="<?= htmlspecialchars($knife['weapon_name']) ?>">
      <button type="submit" style="all:unset;display:contents;">
        <div class="weapon-card <?= ($actualKnife['weapon_name'] == $knife['weapon_name']) ? 'selected' : '' ?>"
             data-name="<?= htmlspecialchars(strtolower($knife['paint_name'])) ?>">
          <div class="card-img-wrap">
            <?php if ($knife['image_url']): ?>
              <img src="<?= htmlspecialchars($knife['image_url']) ?>" loading="lazy" alt="">
            <?php else: ?>
              <div class="no-img">🔪</div>
            <?php endif; ?>
          </div>
          <div class="card-info">
            <div class="card-name"><?= htmlspecialchars($knife['paint_name']) ?></div>
          </div>
        </div>
      </button>
    </form>
    <?php endforeach; ?>
  </div>
</div>

<!-- ==================== GLOVES TAB ==================== -->
<div id="tab-gloves" class="tab-content">
  <?php
  $currentGloveInfo = null;
  if ($currentGloveDefindex > 0 && isset($gloves[$currentGloveDefindex][$currentGlovePaint])) {
    $currentGloveInfo = $gloves[$currentGloveDefindex][$currentGlovePaint];
  } elseif (isset($gloves[0][0])) {
    $currentGloveInfo = $gloves[0][0];
  }
  ?>
  <div class="selected-panel">
    <div>
      <div class="selected-panel-title">Текущие перчатки</div>
      <div class="selected-panel-value"><?= htmlspecialchars($currentGloveInfo ? $currentGloveInfo['paint_name'] : 'Default') ?></div>
    </div>
    <?php if ($currentGloveInfo && $currentGloveInfo['image_url']): ?>
      <img src="<?= htmlspecialchars($currentGloveInfo['image_url']) ?>" class="selected-panel-img" alt="">
    <?php endif; ?>
  </div>

  <div class="search-bar">
    <input type="text" class="search-input" id="search-gloves" placeholder="🔍 Поиск перчаток..." oninput="filterCards('gloves-grid', this.value)">
  </div>

  <div class="section-header">
    <div class="section-title">Перчатки</div>
  </div>

  <div class="weapon-grid" id="gloves-grid">
    <?php
    // Группируем перчатки по defindex
    $gloveGroups = [];
    foreach ($gloves as $def => $paints) {
        foreach ($paints as $paint => $info) {
            $gloveGroups[] = ['defindex'=>$def, 'paint'=>$paint, 'info'=>$info];
        }
    }
    foreach ($gloveGroups as $g):
      $isSelected = ($g['defindex'] == $currentGloveDefindex && $g['paint'] == $currentGlovePaint);
    ?>
    <form method="POST" style="display:contents;">
      <input type="hidden" name="action" value="set_gloves">
      <input type="hidden" name="glove_defindex" value="<?= $g['defindex'] ?>">
      <input type="hidden" name="glove_paint" value="<?= $g['paint'] ?>">
      <button type="submit" style="all:unset;display:contents;">
        <div class="weapon-card <?= $isSelected ? 'selected' : '' ?>"
             data-name="<?= htmlspecialchars(strtolower($g['info']['paint_name'])) ?>">
          <div class="card-img-wrap">
            <?php if ($g['info']['image_url']): ?>
              <img src="<?= htmlspecialchars($g['info']['image_url']) ?>" loading="lazy" alt="">
            <?php else: ?>
              <div class="no-img">🧤</div>
            <?php endif; ?>
          </div>
          <div class="card-info">
            <div class="card-name"><?= htmlspecialchars($g['info']['paint_name']) ?></div>
          </div>
        </div>
      </button>
    </form>
    <?php endforeach; ?>
  </div>
</div>

<!-- ==================== AGENTS TAB ==================== -->
<div id="tab-agents" class="tab-content">
  <div class="selected-panel">
    <div>
      <div class="selected-panel-title">CT Агент</div>
      <div class="selected-panel-value"><?= htmlspecialchars($currentAgentCT ?: 'Default') ?></div>
    </div>
    <div style="margin-left:auto;">
      <div class="selected-panel-title">T Агент</div>
      <div class="selected-panel-value"><?= htmlspecialchars($currentAgentT ?: 'Default') ?></div>
    </div>
  </div>

  <form method="POST">
    <input type="hidden" name="action" value="set_agent">
    <div style="display:grid;grid-template-columns:1fr 1fr;gap:16px;margin-bottom:16px;">
      <div>
        <label class="form-label">CT Агент</label>
        <select name="agent_ct" class="form-select">
          <?php foreach ($agents as $ag):
            if ($ag['team'] != 2) continue;
          ?>
          <option value="<?= htmlspecialchars($ag['model']) ?>" <?= ($currentAgentCT == $ag['model']) ? 'selected' : '' ?>>
            <?= htmlspecialchars($ag['agent_name']) ?>
          </option>
          <?php endforeach; ?>
        </select>
      </div>
      <div>
        <label class="form-label">T Агент</label>
        <select name="agent_t" class="form-select">
          <?php foreach ($agents as $ag):
            if ($ag['team'] != 3) continue;
          ?>
          <option value="<?= htmlspecialchars($ag['model']) ?>" <?= ($currentAgentT == $ag['model']) ? 'selected' : '' ?>>
            <?= htmlspecialchars($ag['agent_name']) ?>
          </option>
          <?php endforeach; ?>
        </select>
      </div>
    </div>
    <button type="submit" class="btn-primary" style="max-width:200px;">💾 Сохранить агентов</button>
  </form>
</div>

</div><!-- /main -->

<!-- ==================== SKIN MODAL ==================== -->
<div class="modal-overlay" id="skinModal">
  <div class="modal-box">
    <div class="modal-header">
      <div class="modal-title" id="modal-title">Выбор скина</div>
      <button class="modal-close" onclick="closeSkinModal()">✕</button>
    </div>
    <div class="modal-body">
      <!-- Preview -->
      <div class="modal-skin-preview">
        <img id="modal-preview-img" src="" alt="">
      </div>
      <div class="modal-skin-name" id="modal-skin-name">—</div>

      <!-- Skin search -->
      <label class="form-label">Поиск скина</label>
      <input type="text" class="form-input" id="modal-search" placeholder="Начни вводить название..." oninput="filterSkinList(this.value)">

      <!-- Skin list -->
      <div class="skin-list" id="modal-skin-list"></div>

      <!-- Wear -->
      <div class="wear-bar-wrap" style="margin-top:16px;">
        <label class="form-label">Состояние</label>
        <select class="form-select" id="modal-wear-preset" onchange="applyWearPreset(this.value)">
          <option value="">— выбрать —</option>
          <option value="0.000001">Factory New</option>
          <option value="0.07">Minimal Wear</option>
          <option value="0.15">Field-Tested</option>
          <option value="0.38">Well-Worn</option>
          <option value="0.45">Battle-Scarred</option>
        </select>
        <div class="form-row">
          <div>
            <label class="form-label">Wear</label>
            <input type="number" class="form-input" id="modal-wear" min="0.000001" max="1" step="0.000001" value="0.000001">
          </div>
          <div>
            <label class="form-label">Seed</label>
            <input type="number" class="form-input" id="modal-seed" min="0" max="1000" value="0">
          </div>
        </div>
      </div>

      <form method="POST" id="modal-form">
        <input type="hidden" name="action" value="set_skin">
        <input type="hidden" name="defindex" id="modal-defindex">
        <input type="hidden" name="paint_id" id="modal-paint-id">
        <input type="hidden" name="wear" id="modal-wear-hidden">
        <input type="hidden" name="seed" id="modal-seed-hidden">
        <button type="submit" class="btn-primary" onclick="prepareSubmit()">✅ Применить скин</button>
      </form>
    </div>
  </div>
</div>

<!-- SKIN DATA -->
<script>
const skinsData = <?php
$out = [];
foreach ($skins as $def => $paints) {
    if (in_array($def, [500,503,505,506,507,508,509,512,514,515,516,517,518,519,520,521,522,523,525,526])) continue;
    if (in_array($def, [5027,5028,5029,5030,5031,5032,5033,5034,5035])) continue;
    $out[$def] = [];
    foreach ($paints as $paintId => $info) {
        $out[$def][$paintId] = [
            'name' => $info['paint_name'],
            'img'  => $info['image_url'],
        ];
    }
}
echo json_encode($out);
?>;

const selectedSkins = <?php echo json_encode($selectedSkins); ?>;

let currentDefindex = null;
let currentPaintId  = null;

function switchTab(name, btn) {
    document.querySelectorAll('.tab-content').forEach(t => t.classList.remove('active'));
    document.querySelectorAll('.nav-tab').forEach(t => t.classList.remove('active'));
    document.getElementById('tab-' + name).classList.add('active');
    btn.classList.add('active');
}

function filterCards(gridId, query) {
    const q = query.toLowerCase();
    const cards = document.getElementById(gridId).querySelectorAll('.weapon-card, [data-name]');
    let visible = 0;
    cards.forEach(c => {
        const name = c.dataset.name || '';
        const show = name.includes(q);
        c.closest('form') ? (c.closest('form').style.display = show ? 'contents' : 'none') : (c.style.display = show ? '' : 'none');
        if (show) visible++;
    });
}

function openSkinModal(defindex, currentPaint, currentWear, currentSeed) {
    currentDefindex = defindex;
    currentPaintId  = currentPaint;
    document.getElementById('modal-defindex').value = defindex;
    document.getElementById('modal-wear').value     = currentWear || 0.000001;
    document.getElementById('modal-seed').value     = currentSeed || 0;

    // Populate skin list
    const list = document.getElementById('modal-skin-list');
    list.innerHTML = '';
    const paints = skinsData[defindex] || {};
    Object.entries(paints).forEach(([paintId, info]) => {
        const div = document.createElement('div');
        div.className = 'skin-list-item' + (parseInt(paintId) === parseInt(currentPaint) ? ' active' : '');
        div.dataset.paintid = paintId;
        div.dataset.name = info.name.toLowerCase();
        div.innerHTML = info.img
            ? `<img src="${info.img}" loading="lazy" alt=""><span class="skin-list-name">${info.name}</span>`
            : `<div class="no-img-sm"></div><span class="skin-list-name">${info.name}</span>`;
        div.onclick = () => selectSkinFromList(paintId, info.name, info.img);
        list.appendChild(div);
    });

    // Set current skin
    if (paints[currentPaint]) {
        updateModalPreview(paints[currentPaint].name, paints[currentPaint].img);
        document.getElementById('modal-paint-id').value = currentPaint;
    }

    document.getElementById('skinModal').classList.add('open');
    document.getElementById('modal-search').value = '';
}

function closeSkinModal() {
    document.getElementById('skinModal').classList.remove('open');
}

document.getElementById('skinModal').addEventListener('click', function(e) {
    if (e.target === this) closeSkinModal();
});

function selectSkinFromList(paintId, name, img) {
    currentPaintId = paintId;
    document.getElementById('modal-paint-id').value = paintId;
    updateModalPreview(name, img);
    document.querySelectorAll('.skin-list-item').forEach(el => {
        el.classList.toggle('active', el.dataset.paintid == paintId);
    });
}

function updateModalPreview(name, img) {
    document.getElementById('modal-skin-name').textContent = name;
    const preview = document.getElementById('modal-preview-img');
    if (img) { preview.src = img; preview.style.display = ''; }
    else { preview.style.display = 'none'; }
}

function filterSkinList(query) {
    const q = query.toLowerCase();
    document.querySelectorAll('.skin-list-item').forEach(el => {
        el.style.display = el.dataset.name.includes(q) ? '' : 'none';
    });
}

function applyWearPreset(val) {
    if (val) document.getElementById('modal-wear').value = val;
}

function prepareSubmit() {
    document.getElementById('modal-wear-hidden').value = document.getElementById('modal-wear').value;
    document.getElementById('modal-seed-hidden').value = document.getElementById('modal-seed').value;
}
</script>

<?php endif; ?>
</body>
</html>
