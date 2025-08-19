<?php
// index.php — متجر بكيفك (ملف واحد جاهز)
// متطلبات: PHP مع file_uploads مفعّل، مجلدات uploads و data قابلة للكتابة.
// بيانات دخول المطوّر:
// user: jamilll
// pass: *#1981

session_start();

/* -------------------- ضبط المتغيرات والمسارات -------------------- */
$dev_user = 'jamilll';
$dev_pass = '*#1981';

define('DATA_DIR', __DIR__ . '/data');
define('APPS_DB', DATA_DIR . '/apps.json');
define('UPLOADS_DIR', __DIR__ . '/uploads');
define('APK_DIR', UPLOADS_DIR . '/apks');
define('SCREEN_DIR', UPLOADS_DIR . '/screens');

/* إنشاء المجلدات إذا لم توجد */
@mkdir(DATA_DIR, 0775, true);
@mkdir(APK_DIR, 0775, true);
@mkdir(SCREEN_DIR, 0775, true);
if (!file_exists(APPS_DB)) file_put_contents(APPS_DB, json_encode([], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

/* تحميل قاعدة البيانات */
$apps = json_decode(file_get_contents(APPS_DB), true) ?: [];

/* فئات افتراضية */
$categories = ['ألعاب','تواصل','تخصيص','أدوات','ترفيه','تعليم','إنتاجية','مالية'];

/* -------------------- تسجيل خروج -------------------- */
if (isset($_GET['logout'])) {
    unset($_SESSION['dev_logged_in']);
    header('Location: ?');
    exit;
}

/* -------------------- معالجة تسجيل الدخول للمطور -------------------- */
$login_error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['login_dev'])) {
    $user = $_POST['username'] ?? '';
    $pass = $_POST['password'] ?? '';
    if ($user === $dev_user && $pass === $dev_pass) {
        $_SESSION['dev_logged_in'] = true;
        header('Location: ?dev=1');
        exit;
    } else {
        $login_error = 'بيانات الدخول غير صحيحة';
    }
}

/* اذا طلب زيار ة وضع المطور ولم يكن مسجلًا، اعرض صفحة تسجيل الدخول */
if (isset($_GET['dev']) && empty($_SESSION['dev_logged_in'])) {
    echo <<<HTML
<!doctype html>
<html lang="ar" dir="rtl">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>دخول المطوّر — متجر بكيفك</title>
<style>
body{background:#f7f9fc;font-family:Tajawal,Arial,Helvetica,sans-serif;display:flex;align-items:center;justify-content:center;height:100vh;margin:0}
form{background:#fff;padding:22px;border-radius:10px;box-shadow:0 6px 22px rgba(0,0,0,0.08);width:100%;max-width:360px}
h2{text-align:center;margin-bottom:14px;color:#222}
input{width:100%;padding:12px;margin-bottom:10px;border:1px solid #e6e9f2;border-radius:8px;font-size:14px}
button{width:100%;padding:12px;background:linear-gradient(90deg,#4f46e5,#0ea5e9);color:#fff;border:none;border-radius:8px;font-size:15px}
.err{background:#fdecea;color:#9b1f19;padding:8px;border-radius:6px;margin-bottom:10px;text-align:center}
.small{font-size:12px;color:#6b7280;text-align:center;margin-top:10px}
</style>
</head>
<body>
<form method="post" autocomplete="off">
<h2>دخول المطوّر</h2>
HTML;
    if (!empty($login_error)) echo "<div class='err'>" . htmlspecialchars($login_error) . "</div>";
    echo <<<HTML
<input type="text" name="username" placeholder="اسم المستخدم" required>
<input type="password" name="password" placeholder="كلمة المرور" required>
<button type="submit" name="login_dev">دخول</button>
<div class="small">أدخل بيانات المطوّر للدخول إلى بوابة الرفع</div>
</form>
</body>
</html>
HTML;
    exit;
}

/* -------------------- معالجة رفع التطبيق (بعد تسجيل الدخول) -------------------- */
$messages = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['upload_app']) && !empty($_SESSION['dev_logged_in'])) {
    $appName = trim($_POST['app_name'] ?? '');
    $category = trim($_POST['category'] ?? '');
    $description = trim($_POST['description'] ?? '');

    if ($appName === '') {
        $messages[] = ['type'=>'error','text'=>'الرجاء إدخال اسم التطبيق.'];
    }

    if (!isset($_FILES['apk_file']) || $_FILES['apk_file']['error'] !== UPLOAD_ERR_OK) {
        $messages[] = ['type'=>'error','text'=>'الرجاء رفع ملف APK صالح.'];
    }

    $apk_ok = false;
    if (isset($_FILES['apk_file']) && $_FILES['apk_file']['error'] === UPLOAD_ERR_OK) {
        $apkName = $_FILES['apk_file']['name'];
        $apkTmp = $_FILES['apk_file']['tmp_name'];
        $ext = strtolower(pathinfo($apkName, PATHINFO_EXTENSION));
        if ($ext === 'apk') $apk_ok = true;
        else $messages[] = ['type'=>'error','text'=>'الملف يجب أن يكون بصيغة .apk فقط'];
    }

    if (empty($messages) && $apk_ok) {
        $id = time() . '-' . bin2hex(random_bytes(3));
        $safeAppName = preg_replace('/[^\p{L}\p{N}_\- ]/u','',$appName);
        $appFolder = APK_DIR . '/' . $id;
        @mkdir($appFolder, 0775, true);

        $apkFilename = $id . '.apk';
        $apkTarget = $appFolder . '/' . $apkFilename;
        if (!move_uploaded_file($apkTmp, $apkTarget)) {
            $messages[] = ['type'=>'error','text'=>'فشل في حفظ ملف الـ APK. تحقق من صلاحيات المجلدات.'];
        } else {
            $screensSaved = [];
            if (!empty($_FILES['screens'])) {
                $files = reArrayFiles($_FILES['screens']);
                foreach ($files as $f) {
                    if ($f['error'] === UPLOAD_ERR_OK) {
                        $sExt = strtolower(pathinfo($f['name'], PATHINFO_EXTENSION));
                        if (in_array($sExt, ['jpg','jpeg','png','webp'])) {
                            $sName = $id . '-' . uniqid() . '.' . $sExt;
                            $sTarget = SCREEN_DIR . '/' . $sName;
                            if (move_uploaded_file($f['tmp_name'], $sTarget)) {
                                $screensSaved[] = 'uploads/screens/' . $sName;
                            }
                        }
                    }
                }
            }

            $icon = count($screensSaved) ? $screensSaved[0] : 'data:image/svg+xml;base64,' . base64_encode(generate_placeholder_svg($safeAppName));

            $appObj = [
                'id'=>$id,
                'name'=>$appName,
                'safe_name'=>$safeAppName,
                'category'=> $category ?: 'أخرى',
                'description'=>$description,
                'apk_path'=>'uploads/apks/' . $id . '/' . $apkFilename,
                'screens'=>$screensSaved,
                'icon'=>$icon,
                'uploaded_at'=>date('Y-m-d H:i:s')
            ];

            $apps[] = $appObj;
            file_put_contents(APPS_DB, json_encode($apps, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
            $messages[] = ['type'=>'success','text'=>'تم رفع التطبيق بنجاح!'];
        }
    }
}

/* -------------------- دوال مساعدة -------------------- */
function reArrayFiles(&$file_post) {
    $files = [];
    $file_count = is_array($file_post['name']) ? count($file_post['name']) : 0;
    $file_keys = array_keys($file_post);
    for ($i=0; $i<$file_count; $i++) {
        foreach ($file_keys as $key) {
            $files[$i][$key] = $file_post[$key][$i];
        }
    }
    return $files;
}
function generate_placeholder_svg($text = '') {
    $t = htmlspecialchars(mb_substr($text,0,2));
    $svg = "<svg xmlns='http://www.w3.org/2000/svg' width='400' height='400'><rect width='100%' height='100%' fill='#eef2ff'/><text x='50%' y='50%' dominant-baseline='middle' text-anchor='middle' font-size='120' font-family='Arial, Helvetica, sans-serif' fill='#4f46e5'>" . $t . "</text></svg>";
    return $svg;
}

/* -------------------- فلترة وبحث وعرض -------------------- */
$filter_cat = $_GET['category'] ?? '';
$search = trim($_GET['q'] ?? '');
$filtered = array_values(array_filter($apps, function($a) use($filter_cat, $search) {
    if ($filter_cat && $a['category'] !== $filter_cat) return false;
    if ($search) {
        $s = mb_strtolower($search);
        return (mb_strpos(mb_strtolower($a['name']), $s) !== false) || (mb_strpos(mb_strtolower($a['description']), $s) !== false);
    }
    return true;
}));

$viewApp = null;
if (isset($_GET['app'])) {
    $aid = $_GET['app'];
    foreach ($apps as $ap) if ($ap['id'] === $aid) { $viewApp = $ap; break; }
}

/* -------------------- طباعة واجهة المستخدم (HTML) -------------------- */
?><!doctype html>
<html lang="ar" dir="rtl">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>متجر بكيفك — متجر التطبيقات</title>
<link href="https://fonts.googleapis.com/css2?family=Tajawal:wght@300;400;700&display=swap" rel="stylesheet">
<style>
:root{
  --bg:#f5f7fb;
  --card:#ffffff;
  --accent1:#4f46e5; /* بنفسجي */
  --accent2:#0ea5e9; /* أزرق */
  --muted:#6b7280;
}
*{box-sizing:border-box;font-family:'Tajawal',Arial,Helvetica,sans-serif}
body{margin:0;background:var(--bg);color:#0b1220}
header{background:linear-gradient(90deg,var(--accent1),var(--accent2));color:#fff;padding:16px 22px;display:flex;align-items:center;justify-content:space-between}
.brand{display:flex;align-items:center;gap:12px}
.logo{background:rgba(255,255,255,0.12);border-radius:8px;padding:8px 12px;color:#fff;font-weight:700}
.store-title{font-size:20px;font-weight:700}
.store-sub{font-size:12px;opacity:0.95}
nav a{color:rgba(255,255,255,0.95);margin-left:12px;text-decoration:none}
.container{max-width:1100px;margin:18px auto;padding:0 12px}
.search-bar{display:flex;gap:8px;margin-bottom:14px;align-items:center}
.search-bar input{flex:1;padding:10px;border-radius:10px;border:1px solid #e6eef7}
.search-bar select{padding:10px;border-radius:10px;border:1px solid #e6eef7}
.search-bar button{padding:10px 14px;border-radius:10px;border:0;background:linear-gradient(90deg,var(--accent1),var(--accent2));color:#fff}
.grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(220px,1fr));gap:14px}
.card{background:var(--card);border-radius:12px;padding:14px;box-shadow:0 6px 20px rgba(8,20,40,0.06)}
.app-thumb{height:150px;border-radius:10px;background:#f2f6ff;display:flex;align-items:center;justify-content:center;overflow:hidden}
.app-thumb img{width:100%;height:100%;object-fit:cover}
.app-title{font-weight:700;margin:10px 0 4px}
.app-meta{color:var(--muted);font-size:13px}
.category-list{display:flex;gap:8px;overflow:auto;padding:8px 0 12px;margin-bottom:8px}
.category-list a{padding:8px 12px;background:#fff;border-radius:10px;text-decoration:none;color:#334;box-shadow:0 4px 12px rgba(15,30,60,0.04)}
footer{margin:28px 0;text-align:center;color:#6b7280;font-size:13px}
.dev-panel{position:fixed;right:18px;bottom:18px;background:linear-gradient(90deg,var(--accent1),var(--accent2));color:#fff;padding:10px;border-radius:12px;box-shadow:0 8px 26px rgba(20,30,90,0.12)}
.dev-modal{position:fixed;inset:0;background:rgba(2,6,23,0.5);display:flex;align-items:center;justify-content:center;padding:18px}
.upload-form{background:#fff;padding:18px;border-radius:10px;width:100%;max-width:760px;box-shadow:0 8px 30px rgba(8,20,40,0.08)}
.upload-form input[type="text"], .upload-form textarea, .upload-form select{width:100%;padding:10px;border-radius:8px;border:1px solid #eef2f8;margin-bottom:10px}
.upload-form input[type="file"]{margin-bottom:10px}
.msg{padding:10px;border-radius:8px;margin-bottom:10px}
.msg.success{background:#e6f4ea;color:#0b6f3a}
.msg.error{background:#fdecea;color:#9b1f19}
.app-screens{display:flex;gap:8px;overflow:auto;padding-top:8px}
.app-screens img{height:120px;border-radius:8px}
.download-btn{display:inline-block;padding:10px 14px;border-radius:8px;background:linear-gradient(90deg,var(--accent1),var(--accent2));color:#fff;text-decoration:none}
@media (max-width:600px){.app-thumb{height:120px}}
</style>
</head>
<body>
<header>
  <div class="brand">
    <div class="logo">بكيفك</div>
    <div>
      <div class="store-title">متجر بكيفك</div>
      <div class="store-sub">تطوير: جميل المصطفى ©</div>
    </div>
  </div>
  <nav>
    <a href="?">الرئيسية</a>
    <?php if (!empty($_SESSION['dev_logged_in'])): ?>
      <a href="?dev=1" style="opacity:0.95">لوحة المطوّر</a>
      <a href="?logout=1" style="opacity:0.95">تسجيل خروج</a>
    <?php else: ?>
      <a href="?dev=1" style="opacity:0.95">المطوّر</a>
    <?php endif; ?>
  </nav>
</header>

<main class="container">
  <?php if (!empty($messages)): ?>
    <div>
      <?php foreach ($messages as $m): ?>
        <div class="msg <?= $m['type']=='success' ? 'success' : 'error' ?>"><?= htmlspecialchars($m['text']) ?></div>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>

  <form class="search-bar" method="get">
    <input type="text" name="q" placeholder="ابحث عن تطبيق أو وصف..." value="<?= htmlspecialchars($search) ?>">
    <select name="category">
      <option value="">كل الفئات</option>
      <?php foreach ($categories as $c): ?>
        <option value="<?= htmlspecialchars($c) ?>" <?= ($filter_cat===$c)?'selected':'' ?>><?= htmlspecialchars($c) ?></option>
      <?php endforeach; ?>
    </select>
    <button type="submit">بحث</button>
  </form>

<?php if ($viewApp): ?>
  <div class="card">
    <div style="display:flex;gap:16px;align-items:center;flex-wrap:wrap">
      <div style="width:160px;flex-shrink:0">
        <div class="app-thumb">
          <?php if (strpos($viewApp['icon'],'data:image')===0): ?>
            <img src="<?= htmlspecialchars($viewApp['icon']) ?>" alt="<?= htmlspecialchars($viewApp['name']) ?>">
          <?php else: ?>
            <img src="<?= htmlspecialchars($viewApp['icon']) ?>" alt="<?= htmlspecialchars($viewApp['name']) ?>">
          <?php endif; ?>
        </div>
      </div>
      <div style="flex:1">
        <h2 style="margin:0"><?= htmlspecialchars($viewApp['name']) ?></h2>
        <div class="app-meta">الفئة: <?= htmlspecialchars($viewApp['category']) ?> — تم الرفع: <?= htmlspecialchars($viewApp['uploaded_at']) ?></div>
        <p style="margin-top:10px"><?= nl2br(htmlspecialchars($viewApp['description'])) ?></p>
        <div style="margin-top:10px">
          <a class="download-btn" href="<?= htmlspecialchars($viewApp['apk_path']) ?>" download>تحميل APK</a>
        </div>
      </div>
    </div>

    <?php if (!empty($viewApp['screens'])): ?>
      <div style="margin-top:14px">
        <h4>لقطات شاشة</h4>
        <div class="app-screens">
          <?php foreach ($viewApp['screens'] as $s): ?>
            <img src="<?= htmlspecialchars($s) ?>">
          <?php endforeach; ?>
        </div>
      </div>
    <?php endif; ?>
  </div>

  <p style="margin-top:12px"><a href="?">عودة للمتجر</a></p>

<?php else: ?>

  <div class="category-list">
    <a href="?">الكل</a>
    <?php foreach ($categories as $c): ?>
      <a href="?category=<?= urlencode($c) ?>"><?= htmlspecialchars($c) ?></a>
    <?php endforeach; ?>
  </div>

  <div class="grid">
    <?php if (empty($filtered)): ?>
      <div class="card">لا توجد نتائج.</div>
    <?php endif; ?>
    <?php foreach ($filtered as $app): ?>
      <div class="card">
        <a href="?app=<?= urlencode($app['id']) ?>" style="text-decoration:none;color:inherit">
          <div class="app-thumb">
            <?php if (strpos($app['icon'],'data:image')===0): ?>
              <img src="<?= htmlspecialchars($app['icon']) ?>" alt="<?= htmlspecialchars($app['name']) ?>">
            <?php else: ?>
              <img src="<?= htmlspecialchars($app['icon']) ?>" alt="<?= htmlspecialchars($app['name']) ?>">
            <?php endif; ?>
          </div>
          <div class="app-title"><?= htmlspecialchars($app['name']) ?></div>
          <div class="app-meta"><?= htmlspecialchars($app['category']) ?></div>
        </a>
      </div>
    <?php endforeach; ?>
  </div>

<?php endif; ?>

  <footer>
    <small>متجر بكيفك — تطوير: جميل المصطفى ©</small>
  </footer>
</main>

<?php if (!empty($_SESSION['dev_logged_in'])): ?>
  <!-- زر لوحة المطور العائمة -->
  <div class="dev-panel">
    <a href="?dev=1" style="color:#fff;text-decoration:none">لوحة المطوّر</a>
  </div>
<?php endif; ?>

<!-- واجهة المطوّر (مودال) -->
<?php if (!empty($_SESSION['dev_logged_in']) && isset($_GET['dev'])): ?>
  <div class="dev-modal">
    <div class="upload-form" role="dialog" aria-modal="true">
      <h3 style="margin-top:0">بوابة المطوّر — رفع تطبيق جديد</h3>
      <p style="color:#6b7280">هنا يمكنك رفع ملف APK ولقطات شاشة وإعطاء اسم ونبذة وفئة.</p>
      <form method="post" enctype="multipart/form-data">
        <label>اسم التطبيق</label>
        <input type="text" name="app_name" required>

        <label>الفئة</label>
        <select name="category">
          <?php foreach ($categories as $c): ?>
            <option value="<?= htmlspecialchars($c) ?>"><?= htmlspecialchars($c) ?></option>
          <?php endforeach; ?>
          <option value="أخرى">أخرى</option>
        </select>

        <label>نبذة عن التطبيق</label>
        <textarea name="description" rows="4"></textarea>

        <label>ملف APK</label>
        <input type="file" name="apk_file" accept=".apk" required>

        <label>لقطات شاشة (اختياري، متعدد)</label>
        <input type="file" name="screens[]" accept="image/*" multiple>

        <div style="margin-top:12px;display:flex;gap:8px;flex-wrap:wrap">
          <button type="submit" name="upload_app" style="padding:10px 14px;border-radius:8px;border:0;background:linear-gradient(90deg,var(--accent1),var(--accent2));color:#fff">رفع التطبيق</button>
          <a href="?" style="padding:10px 14px;border-radius:8px;border:1px solid #eef2f8;text-decoration:none;color:#333">إغلاق</a>
          <a href="?logout=1" style="padding:10px 14px;border-radius:8px;border:1px solid rgba(0,0,0,0.06);text-decoration:none;color:#333">تسجيل خروج</a>
        </div>
      </form>

      <div style="margin-top:12px">
        <strong>معلومات:</strong>
        <ul style="color:#6b7280">
          <li>الملفات تحفظ داخل مجلد uploads/apks و uploads/screens</li>
          <li>بيانات التطبيقات محفوظة في data/apps.json</li>
        </ul>
      </div>
    </div>
  </div>
<?php endif; ?>

</body>
</html>