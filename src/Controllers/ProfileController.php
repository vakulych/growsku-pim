<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Auth;
use App\DB;

final class ProfileController
{
    public function __construct(private array $config) {}

    public function edit(array $args = []): void
    {
        Auth::requireAuth();
        $u = DB::fetch('SELECT id, login, role, full_name, avatar_path, created_at FROM users WHERE id = :i', ['i' => (int)Auth::user()['id']]);
        echo view('profile/edit', [
            'app_name' => $this->config['app_name'],
            'user'     => Auth::user(),
            'me'       => $u,
            'notice'   => flash('notice'),
            'error'    => flash('error'),
        ]);
    }

    public function update(array $args = []): void
    {
        Auth::requireAuth();
        csrf_check();
        $id = (int)Auth::user()['id'];
        $fullName = trim((string)($_POST['full_name'] ?? ''));
        if ($fullName === '') { flash('error', __('Name required')); redirect('/profile'); }

        $data = ['full_name' => mb_substr($fullName, 0, 120)];

        // Avatar upload (optional)
        if (!empty($_FILES['avatar']) && $_FILES['avatar']['error'] === UPLOAD_ERR_OK) {
            $path = $this->storeAvatar($id, $_FILES['avatar']);
            if ($path === null) { redirect('/profile'); }
            $data['avatar_path'] = $path;
        } elseif (!empty($_POST['remove_avatar'])) {
            $old = DB::fetch('SELECT avatar_path FROM users WHERE id = :i', ['i' => $id]);
            if (!empty($old['avatar_path'])) {
                $oldPath = dirname(__DIR__, 2) . '/public/' . ltrim((string)$old['avatar_path'], '/');
                if (is_file($oldPath)) @unlink($oldPath);
            }
            $data['avatar_path'] = null;
        }

        // Optional password change
        $newPass = (string)($_POST['new_password'] ?? '');
        if ($newPass !== '') {
            if (strlen($newPass) < 4) { flash('error', __('Password too short')); redirect('/profile'); }
            $cur = DB::fetch('SELECT password_hash FROM users WHERE id = :i', ['i' => $id]);
            $curPass = (string)($_POST['current_password'] ?? '');
            if (!$cur || !password_verify($curPass, $cur['password_hash'])) {
                flash('error', __('Current password incorrect'));
                redirect('/profile');
            }
            $data['password_hash'] = password_hash($newPass, PASSWORD_BCRYPT);
        }

        DB::update('users', $data, 'id = :id', ['id' => $id]);
        Auth::refresh();
        \App\AuditLogger::log('profile_update', 'user', $id);
        flash('notice', __('Profile updated'));
        redirect('/profile');
    }

    public function saveMenu(): void
    {
        Auth::requireAuth(); csrf_check();
        if (!empty($_POST['reset'])) {
            DB::q('DELETE FROM app_settings WHERE name=:n', ['n'=>'menu_user_'.(int)Auth::user()['id']]);
        } else {
            $paths = $_POST['menu'] ?? [];
            if (!is_array($paths) || count($paths)>30 || array_filter($paths, fn($p)=>!is_string($p))) { http_response_code(422); exit('Invalid menu'); }
            \App\MenuPreferences::save($paths);
        }
        flash('notice', __('Menu saved')); redirect('/profile');
    }

    private function storeAvatar(int $userId, array $file): ?string
    {
        $allowed = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
        $maxBytes = 4 * 1024 * 1024;

        if ($file['size'] > $maxBytes) { flash('error', __('Avatar too large')); return null; }

        $info = @getimagesize($file['tmp_name']);
        $mime = $info['mime'] ?? '';
        if (!$info || !isset($allowed[$mime])) { flash('error', __('Avatar wrong format')); return null; }

        $dir = dirname(__DIR__, 2) . '/public/assets/avatars';
        if (!is_dir($dir)) @mkdir($dir, 0775, true);

        // Square crop + resize to keep avatars light and consistent; always re-encoded as PNG
        $filename = 'u' . $userId . '_' . bin2hex(random_bytes(6)) . '.png';
        $dest = $dir . '/' . $filename;

        $size = 256;
        $src = match ($mime) {
            'image/jpeg' => imagecreatefromjpeg($file['tmp_name']),
            'image/png'  => imagecreatefrompng($file['tmp_name']),
            'image/webp' => imagecreatefromwebp($file['tmp_name']),
            default      => null,
        };
        if (!$src) { flash('error', __('Avatar wrong format')); return null; }

        $w = imagesx($src); $h = imagesy($src);
        $side = min($w, $h);
        $srcX = (int)(($w - $side) / 2);
        $srcY = (int)(($h - $side) / 2);

        $dst = imagecreatetruecolor($size, $size);
        imagealphablending($dst, false);
        imagesavealpha($dst, true);
        $transparent = imagecolorallocatealpha($dst, 0, 0, 0, 127);
        imagefilledrectangle($dst, 0, 0, $size, $size, $transparent);
        imagecopyresampled($dst, $src, 0, 0, $srcX, $srcY, $size, $size, $side, $side);

        imagepng($dst, $dest);
        imagedestroy($src);
        imagedestroy($dst);

        // Remove the previous avatar file, if any
        $old = DB::fetch('SELECT avatar_path FROM users WHERE id = :i', ['i' => $userId]);
        if (!empty($old['avatar_path'])) {
            $oldPath = $dir . '/' . basename((string)$old['avatar_path']);
            if (is_file($oldPath)) @unlink($oldPath);
        }

        return 'assets/avatars/' . $filename;
    }
}
