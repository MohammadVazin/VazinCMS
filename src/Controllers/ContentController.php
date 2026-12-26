<?php
declare(strict_types=1);
namespace VazinCMS\Controllers;
use VazinCMS\{Access,Audit,Auth,BlockEditor,CacheStore,ContentModel,Database,ExtensionRuntime,MediaPipeline,MediaStorage,MenuService,ModuleDatabase,PageCacheService,PostMetaService,RoleManager,RuntimePaths,SearchIndex,Security,SiteContext,SiteScopeMode,SiteScopedContentRepository,SiteScopedMediaService,TaxonomyService,UiLocale,View};

final class ContentController
{
    private const LOCALES = ['fa','ar','en','ru','tr','hy','kk','tg','zh'];

    public function pages(): void
    {
        if (SiteScopeMode::active(Database::connection())) {
            (new SiteScopedAdminContentController())->pages();
            return;
        }
        $user = Auth::requireUser(['owner','admin','support']);
        $pdo = Database::connection();
        $siteId = SiteContext::id();
        $effectiveRole = RoleManager::effectiveRole($pdo, $user);
        if (!in_array($effectiveRole, ['owner','admin','editor','author','contributor'], true)) {
            http_response_code(403);
            View::render('error', ['title' => 'دسترسی غیرمجاز', 'message' => 'نقش شما اجازه مدیریت نوشته‌ها و صفحه‌ها را ندارد.']);
            return;
        }

        $error = null;
        $manualConflict = false;
        $attempted = null;
        $editorBaseOverride = null;
        $editorCsrfVerified = false;

        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            try {
                Security::verifyCsrf();
                $editorCsrfVerified = true;
                $action = (string)($_POST['action'] ?? 'save');
                $id = (int)($_POST['id'] ?? 0);
                if ($action === 'delete') {
                    if ($id < 1) throw new \InvalidArgumentException('محتوا معتبر نیست.');
                    $check = $pdo->prepare('SELECT * FROM cms_pages WHERE id=:id');
                    $check->execute(['id' => $id]);
                    $page = $check->fetch();
                    if (!$page || !ContentModel::canEdit($user, $page)) {
                        throw new \RuntimeException('دسترسی ویرایش این محتوا وجود ندارد.');
                    }
                    ContentModel::trash($pdo, $id, (int)$user['id']);
                    Audit::log('cms.page_trashed', 'محتوای CMS به زباله‌دان منتقل شد', (int)$user['id'], ['page_id' => $id]);
                    SearchIndex::refreshPage($pdo, $id);
                    CacheStore::invalidateTag('content');
                    CacheStore::invalidateTag('page:' . $id);
                    PageCacheService::flushAll();
                    ExtensionRuntime::emit('content.trashed', ['page_id' => $id]);
                    $backType = in_array((string)($_POST['list_type'] ?? ''), ['page','post'], true) ? (string)$_POST['list_type'] : 'all';
                    header('Location: /admin/pages?type=' . $backType . '&trashed=1');
                    return;
                }

                $slug = strtolower(trim((string)($_POST['slug'] ?? '')));
                $locale = (string)($_POST['locale'] ?? 'fa');
                $title = trim((string)($_POST['title'] ?? ''));
                $body = trim((string)($_POST['body'] ?? ''));
                $blockJson = trim((string)($_POST['block_document'] ?? ''));
                $blockDoc = $blockJson !== '' ? BlockEditor::decode($blockJson) : BlockEditor::legacy($body);
                $blockJson = BlockEditor::encode($blockDoc);
                $requestedState = (string)($_POST['status'] ?? 'draft');
                if (!in_array($requestedState, ['draft','pending_review','scheduled','published','private'], true)) {
                    throw new \InvalidArgumentException('وضعیت انتشار معتبر نیست.');
                }
                // Contributors cannot publish directly; escalate to pending_review
                if ($effectiveRole === 'contributor' && in_array($requestedState, ['published','scheduled'], true)) {
                    $requestedState = 'pending_review';
                }

                $contentType = (string)($_POST['content_type'] ?? 'page');
                if ($contentType === 'page' && !in_array($effectiveRole, ['owner','admin','editor'], true)) {
                    throw new \InvalidArgumentException('ایجاد یا ویرایش صفحه ثابت فقط برای سردبیر و مدیر مجاز است.');
                }

                $home = isset($_POST['is_home']) ? 1 : 0;
                $metaTitle = mb_substr(trim((string)($_POST['meta_title'] ?? '')), 0, 255);
                $metaDescription = mb_substr(trim((string)($_POST['meta_description'] ?? '')), 0, 320);
                $canonical = trim((string)($_POST['canonical_url'] ?? ''));
                $featured = trim((string)($_POST['featured_image'] ?? ''));
                $ogTitle = mb_substr(trim((string)($_POST['og_title'] ?? '')), 0, 255);
                $ogDescription = mb_substr(trim((string)($_POST['og_description'] ?? '')), 0, 500);
                $schemaType = (string)($_POST['schema_type'] ?? ($contentType === 'post' ? 'Article' : 'WebPage'));
                $robotsIndex = isset($_POST['robots_index']) ? 1 : 0;
                $robotsFollow = isset($_POST['robots_follow']) ? 1 : 0;
                $publishedInput = trim((string)($_POST['published_at'] ?? ''));

                if (!preg_match('/^[a-z0-9][a-z0-9-]{0,188}$/', $slug)
                    || !in_array($locale, self::LOCALES, true)
                    || mb_strlen($title) < 2
                    || !self::validContentType($pdo, $contentType)
                    || !in_array($schemaType, ['Article','NewsArticle','BlogPosting','WebPage'], true)) {
                    throw new \InvalidArgumentException('اطلاعات محتوا معتبر نیست.');
                }
                if ($canonical !== '' && !filter_var($canonical, FILTER_VALIDATE_URL)) {
                    throw new \InvalidArgumentException('نشانی canonical معتبر نیست.');
                }

                $existingPublished = null;
                if ($id > 0) {
                    $existingQuery = $pdo->prepare('SELECT published_at FROM cms_pages WHERE id=:id');
                    $existingQuery->execute(['id' => $id]);
                    $existing = $existingQuery->fetch();
                    if (!is_array($existing)) throw new \InvalidArgumentException('محتوا پیدا نشد.');
                    $existingPublished = $existing['published_at'] ?: null;
                }

                $publishedAt = $existingPublished;
                if ($publishedInput !== '') {
                    $parsed = \DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $publishedInput);
                    $dateErrors = \DateTimeImmutable::getLastErrors();
                    if (!$parsed || (is_array($dateErrors) && ($dateErrors['warning_count'] > 0 || $dateErrors['error_count'] > 0))) {
                        throw new \InvalidArgumentException('تاریخ انتشار معتبر نیست.');
                    }
                    $publishedAt = $parsed->format('Y-m-d H:i:s');
                } elseif ($requestedState === 'published' && $publishedAt === null && $contentType === 'post') {
                    $publishedAt = gmdate('Y-m-d H:i:s');
                }
                if ($contentType === 'post') {
                    $home = 0;
                }

                // Auto-detect future scheduled date
                if ($requestedState === 'published' && $publishedAt !== null && $publishedAt > gmdate('Y-m-d H:i:s')) {
                    $requestedState = 'scheduled';
                }
                $dbStatus = ($requestedState === 'published') ? 'published' : 'draft';

                $data = [
                    'slug' => $slug, 'locale' => $locale, 'title' => $title, 'body' => $body, 'status' => $dbStatus, 'home' => $home,
                    'meta_title' => $metaTitle, 'meta_description' => $metaDescription, 'canonical_url' => $canonical, 'featured_image' => $featured,
                    'content_type' => $contentType, 'published_at' => $publishedAt, 'robots_index' => $robotsIndex, 'robots_follow' => $robotsFollow,
                    'og_title' => $ogTitle, 'og_description' => $ogDescription, 'schema_type' => $schemaType, 'block_schema_version' => 1, 'block_document' => $blockJson,
                ];
                $id = (new \VazinCMS\EditorPageSave($pdo, $siteId))->save(
                    (int)$user['id'], $id, $data, (string)($_POST['base_revision'] ?? ''),
                    (string)($_POST['draft_key'] ?? ''), (string)($_POST['draft_token'] ?? '')
                );

                // Save extended PostMeta + Taxonomies (Categories & Inline Tags)
                PostMetaService::save($pdo, $siteId, $id, [
                    'editorial_state' => $requestedState,
                    'excerpt' => (string)($_POST['excerpt'] ?? ''),
                    'post_password' => (string)($_POST['post_password'] ?? ''),
                    'is_sticky' => !empty($_POST['is_sticky']),
                    'author_id' => (int)$user['id'],
                ]);
                $catIds = array_map('intval', (array)($_POST['category_ids'] ?? []));
                TaxonomyService::syncObjectTerms($pdo, $siteId, 'page', $id, 'category', $catIds);
                if (isset($_POST['inline_tags'])) {
                    TaxonomyService::syncInlineTags($pdo, $siteId, 'page', $id, $locale, (string)$_POST['inline_tags']);
                }

                Audit::log('cms.page_saved', 'محتوای CMS ذخیره شد', (int)$user['id'], ['page_id' => $id, 'slug' => $slug, 'locale' => $locale, 'content_type' => $contentType, 'state' => $requestedState]);
                SearchIndex::refreshPage($pdo, $id);
                CacheStore::invalidateTag('content');
                CacheStore::invalidateTag('page:' . $id);
                PageCacheService::flushAll();
                ExtensionRuntime::emit('content.saved', ['page_id' => $id, 'actor_id' => (int)$user['id'], 'state' => $requestedState]);
                header('Location: /admin/pages?type=' . ($contentType === 'post' ? 'post' : 'page') . '&saved=1');
                return;
            } catch (\Throwable $errorObject) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                if ($editorCsrfVerified && ($action ?? 'save') === 'save') {
                    $attempted = \VazinCMS\EditorPageSave::attemptedForm($_POST);
                    $editorBaseOverride = is_string($_POST['base_revision'] ?? null) ? $_POST['base_revision'] : '';
                }
                if (\VazinCMS\EditorPageSave::isConflict($errorObject)) {
                    http_response_code(409);
                    $manualConflict = true;
                    $attempted = \VazinCMS\EditorPageSave::attemptedForm($_POST);
                    $error = 'نسخهٔ صفحه یا پیش‌نویس تغییر کرده است؛ چیزی بازنویسی نشد و تغییرات شما در فرم حفظ شده‌اند.';
                } elseif (http_response_code() === 419) {
                    $error = 'نشست یا توکن فرم معتبر نیست؛ صفحه را دوباره باز کنید.';
                } elseif (in_array($errorObject->getMessage(), ['manual_save_access_denied','manual_save_content_unavailable'], true)) {
                    http_response_code(403);
                    $error = 'دسترسی ویرایش این محتوا تأیید نشد.';
                } else {
                    $error = $errorObject instanceof \InvalidArgumentException ? $errorObject->getMessage() : 'محتوا ذخیره نشد.';
                }
            }
        }
        $pages = $pdo->query("SELECT * FROM cms_pages WHERE trash_status='active' ORDER BY locale,is_home DESC,id DESC")->fetchAll();
        $edit = null;
        $editId = (int)($_GET['edit'] ?? 0);
        if ($editId) {
            $s = $pdo->prepare('SELECT * FROM cms_pages WHERE id=:id');
            $s->execute(['id' => $editId]);
            $edit = $s->fetch() ?: null;
        }
        if ($attempted !== null) $edit = $attempted;
        View::render('pages', compact('user','pages','edit','error','manualConflict','editorBaseOverride'));
    }

    public function autosave(): void
    {
        if (in_array(($_POST['editor_protocol'] ?? ''), ['blocks-v1','new-page-v1'], true)) {
            (new EditorAutosaveController())->handle();
            return;
        }
        if (SiteScopeMode::active(Database::connection())) {
            (new SiteScopedAdminContentController())->autosave();
            return;
        }
        $user = Access::require('content');
        Security::verifyCsrf();
        $pdo = Database::connection();
        $pageId = (int)($_POST['page_id'] ?? 0);
        if ($pageId < 1) throw new \InvalidArgumentException('page_id required');
        $q = $pdo->prepare('SELECT * FROM cms_pages WHERE id=:id');
        $q->execute(['id' => $pageId]);
        $page = $q->fetch();
        if (!$page || !ContentModel::canEdit($user, $page)) {
            http_response_code(403);
            return;
        }
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => true] + ContentModel::autosave($pdo, $pageId, (int)$user['id'], (string)($_POST['title'] ?? ''), (string)($_POST['body'] ?? ''), ['locale' => (string)($_POST['locale'] ?? '')]), JSON_UNESCAPED_UNICODE);
    }

    public function restoreTrash(): void
    {
        if (SiteScopeMode::active(Database::connection())) {
            (new SiteScopedAdminContentController())->restoreTrash();
            return;
        }
        $user = Access::require('content');
        Security::verifyCsrf();
        $pdo = Database::connection();
        $id = (int)($_POST['id'] ?? 0);
        $q = $pdo->prepare('SELECT * FROM cms_pages WHERE id=:id');
        $q->execute(['id' => $id]);
        $page = $q->fetch();
        if (!$page || !ContentModel::canEdit($user, $page)) {
            http_response_code(403);
            return;
        }
        ContentModel::restore($pdo, $id);
        PageCacheService::flushAll();
        Audit::log('cms.page_restored', 'محتوای CMS از زباله‌دان بازیابی شد', (int)$user['id'], ['page_id' => $id]);
        header('Location: /admin/pages?restored=1');
    }

    private static function validContentType($pdo, string $key): bool
    {
        $q = $pdo->prepare('SELECT 1 FROM cms_content_types WHERE content_key=:key');
        $q->execute(['key' => $key]);
        return (bool)$q->fetchColumn();
    }

    public function menus(): void
    {
        if (SiteScopeMode::active(Database::connection())) {
            (new SiteScopedAdminContentController())->menus();
            return;
        }
        $user = Access::require('content');
        $pdo = Database::connection();
        $error = null;
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            Security::verifyCsrf();
            try {
                $action = (string)($_POST['action'] ?? 'save');
                $id = (int)($_POST['id'] ?? 0);
                if ($action === 'delete') {
                    $pdo->prepare('DELETE FROM cms_menu_items WHERE id=:id')->execute(['id' => $id]);
                    PageCacheService::flushAll();
                } else {
                    MenuService::saveItem($pdo, $_POST);
                }
                Audit::log('cms.menu_changed', 'منوی سایت تغییر کرد', (int)$user['id']);
                header('Location: /admin/menus');
                return;
            } catch (\Throwable $e) {
                $error = $e instanceof \InvalidArgumentException ? $e->getMessage() : 'منو ذخیره نشد.';
            }
        }
        $items = MenuService::listAll($pdo);
        $quickPages = $pdo->query("SELECT id, locale, slug, title, is_home FROM cms_pages WHERE status='published' AND trash_status='active' ORDER BY id DESC LIMIT 12")->fetchAll();
        $quickCategories = TaxonomyService::listTerms($pdo, SiteContext::id(), 'category');
        $title = 'فهرست‌ها و منوها';
        View::render('menus', compact('user','items','quickPages','quickCategories','error','title'));
    }

    public function media(): void
    {
        if (SiteScopeMode::active(Database::connection())) {
            (new SiteScopedAdminContentController())->media();
            return;
        }
        $user = Access::require('content');
        $pdo = Database::connection();
        $error = null;
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            Security::verifyCsrf();
            try {
                $action = (string)($_POST['action'] ?? 'upload');
                if ($action === 'delete') {
                    $id = (int)($_POST['id'] ?? 0);
                    $s = $pdo->prepare('SELECT stored_name FROM cms_media WHERE id=:id');
                    $s->execute(['id' => $id]);
                    $name = $s->fetchColumn();
                    if ($name) {
                        $pdo->prepare('DELETE FROM cms_media WHERE id=:id')->execute(['id' => $id]);
                        $file = RuntimePaths::uploads() . '/' . $name;
                        if (is_file($file)) @unlink($file);
                    }
                } elseif ($action === 'update_alt') {
                    $id = (int)($_POST['id'] ?? 0);
                    $alt = mb_substr(trim((string)($_POST['alt_text'] ?? '')), 0, 255);
                    $pdo->prepare('UPDATE cms_media SET alt_text=:alt WHERE id=:id')->execute(['alt' => $alt, 'id' => $id]);
                } else {
                    $file = $_FILES['media'] ?? null;
                    if (!$file || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) throw new \InvalidArgumentException('فایل برای بارگذاری انتخاب نشده است.');
                    if ((int)$file['size'] > 10 * 1024 * 1024) throw new \InvalidArgumentException('حداکثر حجم فایل ۱۰ مگابایت است.');
                    $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
                    $allowed = ['image/jpeg' => 'jpg','image/png' => 'png','image/webp' => 'webp','image/gif' => 'gif','application/pdf' => 'pdf'];
                    if (!isset($allowed[$mime])) throw new \InvalidArgumentException('فقط JPG، PNG، WebP، GIF و PDF مجاز است.');
                    $inspect = MediaPipeline::inspect($file['tmp_name'], $mime);
                    $duplicate = MediaPipeline::duplicate($pdo, $inspect['sha256']);
                    if ($duplicate !== null) throw new \InvalidArgumentException('این فایل قبلاً در کتابخانه وجود دارد.');
                    $stored = bin2hex(random_bytes(16)) . '.' . $allowed[$mime];
                    $dir = RuntimePaths::uploads();
                    if (!move_uploaded_file($file['tmp_name'], $dir . '/' . $stored)) throw new \RuntimeException('فایل ذخیره نشد.');
                    $alt = mb_substr(trim((string)($_POST['alt_text'] ?? '')), 0, 255);
                    $pdo->prepare("INSERT INTO cms_media(file_name,stored_name,mime_type,file_size,alt_text,uploaded_by,width,height,sha256,storage_driver,storage_key,metadata_json) VALUES(:file_name,:stored_name,:mime_type,:file_size,:alt_text,:uploaded_by,:width,:height,:sha256,:storage_driver,:storage_key,:metadata)")->execute([
                        'file_name' => basename((string)$file['name']), 'stored_name' => $stored, 'mime_type' => $mime, 'file_size' => $file['size'],
                        'alt_text' => $alt, 'uploaded_by' => $user['id'], 'width' => $inspect['width'], 'height' => $inspect['height'],
                        'sha256' => $inspect['sha256'], 'storage_driver' => 'local', 'storage_key' => $stored, 'metadata' => '{}',
                    ]);
                    $mediaId = (int)$pdo->lastInsertId();
                    foreach (MediaPipeline::derivatives($dir . '/' . $stored, $mime, $stored) as $d) {
                        $pdo->prepare('INSERT INTO cms_media_derivatives(media_id,variant,stored_name,mime_type,width,height,file_size,sha256) VALUES(:media,:variant,:stored,:mime,:width,:height,:size,:sha)')->execute([
                            'media' => $mediaId, 'variant' => $d['variant'], 'stored' => $d['stored_name'], 'mime' => $d['mime_type'],
                            'width' => $d['width'], 'height' => $d['height'], 'size' => $d['file_size'], 'sha' => $d['sha256'],
                        ]);
                    }
                }
                CacheStore::invalidateTag('media');
                Audit::log('cms.media_changed', 'کتابخانه رسانه تغییر کرد', (int)$user['id']);
                header('Location: /admin/media');
                return;
            } catch (\Throwable $e) {
                $error = $e instanceof \InvalidArgumentException ? $e->getMessage() : 'رسانه ذخیره نشد.';
            }
        }
        $media = $pdo->query('SELECT * FROM cms_media ORDER BY id DESC')->fetchAll();
        $title = 'کتابخانه رسانه';
        View::render('media', compact('user','media','error','title'));
    }

    public function mediaPicker(): void
    {
        if (SiteScopeMode::active(Database::connection())) {
            (new SiteScopedAdminContentController())->mediaPicker();
            return;
        }
        Access::require('content');
        $pdo = Database::connection();
        $rows = $pdo->query('SELECT m.*, (SELECT stored_name FROM cms_media_derivatives d WHERE d.media_id=m.id ORDER BY width DESC LIMIT 1) AS derivative_name FROM cms_media m ORDER BY m.id DESC LIMIT 200')->fetchAll();
        $items = [];
        foreach ($rows as $r) {
            $items[] = [
                'id' => (int)$r['id'], 'name' => $r['file_name'], 'mime' => $r['mime_type'],
                'width' => $r['width'] !== null ? (int)$r['width'] : null,
                'height' => $r['height'] !== null ? (int)$r['height'] : null,
                'alt' => $r['alt_text'], 'url' => MediaStorage::publicUrl((string)$r['stored_name']),
            ];
        }
        header('Cache-Control: no-store');
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => true, 'items' => $items], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    public function publicMedia(string $name): void
    {
        if (!preg_match('/^[a-f0-9]{32}\.(?:jpg|png|webp|gif|pdf)$/', $name)) { http_response_code(404); return; }
        $pdo = Database::connection();
        if (SiteScopeMode::active($pdo)) {
            $row = (new SiteScopedContentRepository($pdo, SiteContext::id()))->mediaByStoredName($name);
        } else {
            $s = $pdo->prepare('SELECT mime_type,file_size FROM cms_media WHERE stored_name=:name LIMIT 1');
            $s->execute(['name' => $name]);
            $row = $s->fetch();
        }
        $allowed = ['image/jpeg','image/png','image/webp','image/gif','application/pdf'];
        $path = null;
        if ($row) {
            try {
                $path = SiteScopeMode::active($pdo) ? SiteScopedMediaService::filePath(SiteContext::id(), $name) : RuntimePaths::uploads() . '/' . $name;
            } catch (\Throwable) {
                $path = null;
            }
        }
        if (!$row || !in_array((string)$row['mime_type'], $allowed, true) || $path === null || !is_file($path)) { http_response_code(404); return; }
        header('X-Content-Type-Options: nosniff');
        header('Content-Type: ' . (string)$row['mime_type']);
        header('Content-Length: ' . (string)filesize($path));
        header('Cache-Control: public, max-age=31536000, immutable');
        readfile($path);
    }

    public function revisions(): void
    {
        (new ContentRevisionsController())->handle();
    }

    public function settings(): void
    {
        if (SiteScopeMode::active(Database::connection())) {
            (new SiteScopedAdminContentController())->settings();
            return;
        }
        $user = Auth::requireUser(['owner','admin']);
        $pdo = Database::connection();
        $message = null;
        $error = null;
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            Security::verifyCsrf();
            $enabled = array_values(array_intersect(self::LOCALES, (array)($_POST['enabled_locales'] ?? [])));
            $default = (string)($_POST['default_locale'] ?? 'fa');
            $profile = (string)($_POST['site_profile'] ?? 'corporate');
            if (!$enabled || !in_array($default, $enabled, true)) {
                $error = 'حداقل یک زبان فعال کنید و زبان پیش‌فرض را از میان زبان‌های فعال انتخاب کنید.';
            } elseif (!in_array($profile, \VazinCMS\BlueprintManager::validProfiles(), true)) {
                $error = 'پروفایل نمایش سایت معتبر نیست.';
            } else {
                foreach (['site_name','site_tagline','site_description','logo_url','default_locale','contact_email','contact_phone','contact_address','site_profile','primary_color','hero_title','hero_text','hero_badge','primary_cta_label','primary_cta_url','secondary_cta_label','secondary_cta_url','stats_json','features_json','steps_json','faq_json','social_telegram','social_instagram','social_youtube','footer_text','posts_per_page','comments_policy','robots_txt_custom'] as $key) {
                    $value = trim((string)($_POST[$key] ?? ''));
                    $s = $pdo->prepare('INSERT INTO cms_settings(setting_key,setting_value) VALUES(:key,:value) ON CONFLICT(setting_key) DO UPDATE SET setting_value=:value2,updated_at=CURRENT_TIMESTAMP');
                    $s->execute(['key' => $key, 'value' => $value, 'value2' => $value]);
                }
                $value = json_encode($enabled, JSON_UNESCAPED_UNICODE);
                $s = $pdo->prepare('INSERT INTO cms_settings(setting_key,setting_value) VALUES(:key,:value) ON CONFLICT(setting_key) DO UPDATE SET setting_value=:value2,updated_at=CURRENT_TIMESTAMP');
                $s->execute(['key' => 'enabled_locales', 'value' => $value, 'value2' => $value]);
                CacheStore::invalidateTag('settings');
                CacheStore::invalidateTag('content');
                PageCacheService::flushAll();
                Audit::log('cms.settings_saved', 'هویت و محتوای سایت ذخیره شد', (int)$user['id'], ['enabled_locales' => $enabled, 'site_profile' => $profile]);
                $message = 'تنظیمات سایت ذخیره شد.';
            }
        }
        $settings = [];
        foreach ($pdo->query('SELECT setting_key,setting_value FROM cms_settings')->fetchAll() as $row) $settings[$row['setting_key']] = $row['setting_value'];
        $enabledLocales = json_decode((string)($settings['enabled_locales'] ?? '["fa","ru","en"]'), true) ?: ['fa'];
        View::render('cms-settings', compact('user','settings','enabledLocales','message','error'));
    }

    public function modules(): void
    {
        Auth::requireUser(['owner']);
        header('Location: /admin/extensions');
    }

    public function home(?string $locale = null): void
    {
        $pdo = Database::connection();
        $scoped = SiteScopeMode::active($pdo);
        $repo = $scoped ? new SiteScopedContentRepository($pdo, SiteContext::id()) : null;
        $settings = $this->settingsMap();
        $default = $settings['default_locale'] ?? 'en';
        $enabled = json_decode((string)($settings['enabled_locales'] ?? '[]'), true);
        if (!is_array($enabled) || !$enabled) $enabled = ['fa','ru','en'];
        $locale = $locale ?: UiLocale::detect();
        if (!in_array($locale, $enabled, true)) {
            $locale = in_array($default, $enabled, true) ? $default : (string)$enabled[0];
        }
        if ($scoped) {
            $page = $repo->homePage($locale);
        } else {
            $s = $pdo->prepare("SELECT * FROM cms_pages WHERE locale=:locale AND status='published' AND trash_status='active' AND is_home=1 LIMIT 1");
            $s->execute(['locale' => $locale]);
            $page = $s->fetch();
            if (!$page) {
                $s = $pdo->prepare("SELECT * FROM cms_pages WHERE locale=:locale AND status='published' AND trash_status='active' AND content_type='page' ORDER BY id LIMIT 1");
                $s->execute(['locale' => $locale]);
                $page = $s->fetch();
            }
        }
        $siteName = trim((string)($settings['site_name'] ?? ''));
        if ($siteName === '') $siteName = (string)($_SERVER['HTTP_HOST'] ?? 'Website');
        $profile = (string)($settings['site_profile'] ?? 'corporate');
        $homeMeta = $page ? PostMetaService::get($pdo, SiteContext::id(), (int)$page['id']) : [];
        if ($page && !$this->isReleased($page, $homeMeta)) $page = null;
        if ($page && !empty($homeMeta['has_password'])) {
            $this->page($locale, (string)$page['slug']);
            return;
        }
        $view = (string)ExtensionRuntime::filter('site.home_view', 'site-home', ['profile' => $profile, 'locale' => $locale]);
        $latestPosts = [];
        $shopPreview = [];
        $editorialHome = false;
        if ($view === 'site-home') {
            if ($repo) $latestPosts = $repo->latestPosts($locale);
            try {
                $activeTheme = \VazinCMS\ExtensionManager::activeTheme();
                $editorialHome = ($activeTheme['extension_key'] ?? '') === 'vazin-editorial';
                if (($activeTheme['extension_key'] ?? '') === 'vazin-storefront'
                    && \VazinCMS\ExtensionManager::isActive('module', 'vazin-commerce')) {
                    $shop = new ModuleDatabase($pdo, 'vazin-commerce', SiteContext::id());
                    foreach ($shop->where('products', ['status' => 'active'], 'id DESC', 3) as $product) {
                        if (!preg_match('/\A[a-z0-9][a-z0-9-]{0,160}\z/', (string)$product['slug'])) continue;
                        $shopPreview[] = array_intersect_key($product, array_flip([
                            'slug', 'title', 'image_url', 'price', 'currency', 'is_digital', 'stock',
                        ]));
                    }
                }
            } catch (\Throwable) {
                // A store may be active before its first catalog has been initialized.
                $shopPreview = [];
            }
        }
        View::renderPublic($view, [
            'locale' => $locale, 'page' => $page, 'settings' => $settings, 'profile' => $profile,
            'latestPosts' => $latestPosts, 'shopPreview' => $shopPreview, 'editorialHome' => $editorialHome,
            'meta' => $this->pageMeta($page), 'menu' => $this->menu($locale), 'siteName' => $siteName,
        ]);
    }

    public function page(string $locale, string $slug): void
    {
        $pdo = Database::connection();
        $siteId = SiteContext::id();
        if (SiteScopeMode::active($pdo)) {
            $page = (new SiteScopedContentRepository($pdo, $siteId))->publicPage($locale, $slug);
        } else {
            $s = $pdo->prepare("SELECT * FROM cms_pages WHERE locale=:locale AND slug=:slug AND status='published' AND trash_status='active' LIMIT 1");
            $s->execute(['locale' => $locale, 'slug' => $slug]);
            $page = $s->fetch();
        }
        $postMeta = $page ? PostMetaService::get($pdo, $siteId, (int)$page['id']) : [];
        if (!$page || !$this->isReleased($page, $postMeta)) {
            http_response_code(404);
            View::renderPublic('not-found', ['locale' => $locale, 'page' => null, 'meta' => $this->pageMeta(null), 'menu' => $this->menu($locale), 'siteName' => $this->setting('site_name', 'VazinCMS')]);
            return;
        }

        $pageId = (int)$page['id'];
        $passwordRequired = false;
        $passwordError = null;
        if (!empty($postMeta['has_password'])) {
            header('Cache-Control: private, no-store');
            $unlockedKey = 'unlocked_page_' . $siteId . '_' . $pageId;
            if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && is_string($_POST['post_password'] ?? null)) {
                if (PostMetaService::verifyPassword($pdo, $siteId, $pageId, (string)$_POST['post_password'])) {
                    $_SESSION[$unlockedKey] = true;
                } else {
                    $passwordError = \VazinCMS\SiteLocale::labels($locale)['incorrect'];
                }
            }
            if (empty($_SESSION[$unlockedKey])) {
                $passwordRequired = true;
            }
        }

        if ($passwordRequired) {
            // Pass only the title to all theme, metadata and custom layout renderers.
            $lockedTitle = (string)$page['title'];
            View::renderPublic('cms-page', [
                'locale' => $locale, 'page' => ['title' => $lockedTitle],
                'passwordRequired' => true, 'passwordError' => $passwordError,
                'meta' => ['title' => $lockedTitle, 'description' => ''],
                'menu' => $this->menu($locale),
                'siteName' => $this->setting('site_name', 'VazinCMS'),
            ]);
            return;
        }

        $pageTerms = TaxonomyService::objectTerms($pdo, $siteId, 'page', $pageId);
        $commentsHtml = '';
        if (($page['content_type'] ?? 'page') === 'post' && ($this->setting('comments_policy', 'moderated') !== 'closed') && \VazinCMS\BlockRegistry::has('vazin-comments/reviews')) {
            $commentsHtml = \VazinCMS\BlockRegistry::render('vazin-comments/reviews', [
                'target_type' => 'post',
                'target_id' => $pageId,
            ]);
        }

        View::renderPublic('cms-page', [
            'locale' => $locale,
            'page' => $page,
            'pageTerms' => $pageTerms,
            'commentsHtml' => $commentsHtml,
            'passwordRequired' => $passwordRequired,
            'passwordError' => $passwordError,
            'meta' => $this->pageMeta($page),
            'menu' => $this->menu($locale),
            'siteName' => $this->setting('site_name', 'VazinCMS'),
        ]);
    }

    public function publicSearch(string $locale): void
    {
        $pdo = Database::connection();
        $siteId = SiteContext::id();
        $query = is_string($_GET['q'] ?? null) ? trim($_GET['q']) : '';
        $labels = \VazinCMS\SiteLocale::labels($locale);
        $results = [];
        if ($query !== '') {
            $lowerQuery = mb_strtolower($query);
            foreach (SearchIndex::search($pdo, $query, $locale) as $item) {
                if (!preg_match('/\A[a-z0-9][a-z0-9-]{0,188}\z/', (string)($item['slug'] ?? ''))) continue;
                $results[] = [
                    'kind_label' => $labels[($item['content_type'] ?? 'page') === 'post' ? 'post' : 'page'],
                    'title' => (string)($item['title'] ?? ''),
                    'url' => '/' . $locale . '/page/' . ($item['slug'] ?? ''),
                    'excerpt' => (string)($item['snippet'] ?? $item['excerpt'] ?? ''),
                ];
            }
            // Omit links to disabled modules, unpublished rows or non-routable slugs.
            foreach ([
                ['vazin-commerce', 'products', 'active', 'shop', 'product'],
                ['vazin-lms', 'courses', 'published', 'courses', 'course'],
            ] as [$key, $table, $state, $base, $kind]) {
                try {
                    if (!\VazinCMS\ExtensionManager::isActive('module', $key)) continue;
                    $db = new ModuleDatabase($pdo, $key, $siteId);
                    foreach ($db->where($table, ['status' => $state], 'id DESC', 30) as $item) {
                        if (!preg_match('/\A[a-z0-9][a-z0-9-]{0,160}\z/', (string)$item['slug'])) continue;
                        $text = mb_strtolower($item['title'] . ' ' . $item['summary']);
                        if (!str_contains($text, $lowerQuery)) continue;
                        $results[] = [
                            'kind_label' => $labels[$kind],
                            'title' => (string)$item['title'],
                            'url' => '/' . $base . '/' . $item['slug'] . '?ui_lang=' . rawurlencode($locale),
                            'excerpt' => mb_substr((string)$item['summary'], 0, 140),
                        ];
                    }
                } catch (\Throwable) {
                    // Optional module storage may not exist on a new installation.
                    continue;
                }
            }
        }
        $siteName = $this->setting('site_name', 'VazinCMS');
        View::renderPublic('search', [
            'locale' => $locale,
            'query' => $query,
            'results' => $results,
            'siteName' => $siteName,
            'menu' => $this->menu($locale),
            'meta' => ['title' => $labels['search'] . ' ' . $query . ' | ' . $siteName, 'robots' => 'noindex,follow'],
        ]);
    }

    public function archive(string $locale): void
    {
        $raw = $_GET['p'] ?? '1';
        if (!is_string($raw) || !ctype_digit($raw) || (int)$raw < 1 || (int)$raw > 10000) {
            http_response_code(400);
            View::renderPublic('not-found', ['locale' => $locale, 'menu' => $this->menu($locale)]);
            return;
        }
        $archive = (new \VazinCMS\SiteCanvas(Database::connection(), SiteContext::id()))->archive($locale, (int)$raw);
        if ((int)$raw > $archive['pages']) {
            http_response_code(404);
            View::renderPublic('not-found', ['locale' => $locale, 'menu' => $this->menu($locale)]);
            return;
        }
        $archiveTitle = \VazinCMS\SiteLocale::labels($locale)['archive'];
        View::renderPublic('cms-archive', ['locale' => $locale, 'archive' => $archive, 'archiveTitle' => $archiveTitle, 'menu' => $this->menu($locale), 'siteName' => $this->setting('site_name', 'VazinCMS'), 'meta' => ['title' => $archiveTitle, 'description' => '']]);
    }

    public function module(string $locale, string $key): void
    {
        $s = Database::connection()->prepare('SELECT * FROM cms_modules WHERE module_key=:key AND is_enabled=1');
        $s->execute(['key' => $key]);
        $module = $s->fetch();
        if (!$module) {
            http_response_code(404);
            View::renderPublic('not-found', ['locale' => $locale, 'menu' => $this->menu($locale)]);
            return;
        }
        View::renderPublic('module', ['locale' => $locale, 'module' => $module, 'menu' => $this->menu($locale), 'siteName' => $this->setting('site_name', 'VazinCMS')]);
    }

    private function menu(string $locale): array
    {
        $pdo = Database::connection();
        if (SiteScopeMode::active($pdo)) {
            $items = (new SiteScopedContentRepository($pdo, SiteContext::id()))->menuItems($locale);
        } else {
            $s = $pdo->prepare('SELECT label,url FROM cms_menu_items WHERE locale=:locale AND is_enabled=1 ORDER BY position,id');
            $s->execute(['locale' => $locale]);
            $items = $s->fetchAll();
        }
        $seenLabels = [];
        $seenUrls = [];
        $unique = [];
        foreach ($items as $item) {
            $label = mb_strtolower(trim((string)$item['label']));
            $url = rtrim((string)$item['url'], '/') ?: '/';
            if (isset($seenLabels[$label]) || isset($seenUrls[$url])) continue;
            $seenLabels[$label] = true;
            $seenUrls[$url] = true;
            $unique[] = $item;
        }
        return $unique;
    }

    private function setting(string $key, string $default): string
    {
        $pdo = Database::connection();
        if (SiteScopeMode::active($pdo)) {
            $map = (new SiteScopedContentRepository($pdo, SiteContext::id()))->settingsMap();
            return (string)($map[$key] ?? $default);
        }
        $s = $pdo->prepare('SELECT setting_value FROM cms_settings WHERE setting_key=:key');
        $s->execute(['key' => $key]);
        return (string)($s->fetchColumn() ?: $default);
    }

    private function settingsMap(): array
    {
        $pdo = Database::connection();
        if (SiteScopeMode::active($pdo)) return (new SiteScopedContentRepository($pdo, SiteContext::id()))->settingsMap();
        $map = [];
        foreach ($pdo->query('SELECT setting_key,setting_value FROM cms_settings')->fetchAll() as $row) $map[$row['setting_key']] = $row['setting_value'];
        return $map;
    }

    private function isReleased(array $page, array $metadata): bool
    {
        $state = (string)($metadata['editorial_state'] ?? '');
        if ($state !== '' && $state !== 'published') return false;
        $date = trim((string)($page['published_at'] ?? ''));
        if ($date === '') return true;
        try {
            return new \DateTimeImmutable($date, new \DateTimeZone('UTC')) <= new \DateTimeImmutable('now');
        } catch (\Exception) {
            return false;
        }
    }

    private function pageMeta(array|false|null $page): array
    {
        if (!$page) return ['title' => '', 'description' => '', 'canonical' => ''];
        $description = trim((string)($page['meta_description'] ?? ''));
        if ($description === '') $description = mb_substr(trim(preg_replace('/\s+/u', ' ', strip_tags((string)$page['body'])) ?? ''), 0, 180);
        $base = rtrim((string)getenv('APP_URL'), '/');
        $canonical = trim((string)($page['canonical_url'] ?? ''));
        if ($canonical === '' && $base !== '') $canonical = $base . (!empty($page['is_home']) ? '/' . $page['locale'] : '/' . $page['locale'] . '/page/' . $page['slug']);
        $image = trim((string)($page['featured_image'] ?? ''));
        if ($image !== '' && str_starts_with($image, '/') && $base !== '') $image = $base . $image;
        $isPost = ($page['content_type'] ?? 'page') === 'post';
        return [
            'title' => $page['meta_title'] ?: $page['title'],
            'description' => $description,
            'canonical' => $canonical,
            'robots' => (!empty($page['robots_index']) ? 'index' : 'noindex') . ',' . (!empty($page['robots_follow']) ? 'follow' : 'nofollow') . ',max-image-preview:large',
            'og_title' => $page['og_title'] ?: $page['title'],
            'og_description' => $page['og_description'] ?: $description,
            'image' => $image,
            'type' => $isPost ? 'article' : 'website',
            'published_at' => $page['published_at'] ?? null,
            'updated_at' => $page['updated_at'] ?? null,
            'schema_type' => $page['schema_type'] ?: ($isPost ? 'Article' : 'WebPage'),
        ];
    }
}
