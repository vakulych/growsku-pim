<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Auth;
use App\DB;

final class UsersController
{
    public function __construct(private array $config) {}

    public function index(): void
    {
        Auth::requireAdmin();
        $users = DB::fetchAll('SELECT id, login, role, full_name, is_active, created_at FROM users ORDER BY id');
        echo view('users/index', [
            'app_name' => $this->config['app_name'],
            'user'     => Auth::user(),
            'users'    => $users,
            'notice'   => flash('notice'),
            'error'    => flash('error'),
        ]);
    }

    public function create(): void
    {
        Auth::requireAdmin();
        csrf_check();
        $login = trim((string)($_POST['login'] ?? ''));
        $pass  = (string)($_POST['password'] ?? '');
        $role  = ($_POST['role'] ?? '') === 'admin' ? 'admin' : 'manager';
        $full  = trim((string)($_POST['full_name'] ?? ''));
        if ($login === '' || strlen($pass) < 4) { flash('error', __('Login password required')); redirect('/users'); }
        try {
            DB::insert('users', [
                'login'         => mb_substr($login, 0, 64),
                'password_hash' => password_hash($pass, PASSWORD_BCRYPT),
                'role'          => $role,
                'full_name'     => mb_substr($full, 0, 120) ?: null,
            ]);
            flash('notice', __('User created'));
        } catch (\Throwable $e) {
            flash('error', __('Create failed') . $e->getMessage());
        }
        redirect('/users');
    }

    public function update(array $args): void
    {
        Auth::requireAdmin();
        csrf_check();
        $id = (int)$args['id'];
        $data = [
            'full_name' => trim((string)($_POST['full_name'] ?? '')) ?: null,
            'role'      => ($_POST['role'] ?? 'manager') === 'admin' ? 'admin' : 'manager',
            'is_active' => !empty($_POST['is_active']) ? 1 : 0,
        ];
        $pass = (string)($_POST['password'] ?? '');
        if ($pass !== '') {
            if (strlen($pass) < 4) { flash('error', __('Password too short')); redirect('/users'); }
            $data['password_hash'] = password_hash($pass, PASSWORD_BCRYPT);
        }
        DB::update('users', $data, 'id = :id', ['id' => $id]);
        flash('notice', __('Updated'));
        redirect('/users');
    }

    public function delete(array $args): void
    {
        Auth::requireAdmin();
        csrf_check();
        $id = (int)$args['id'];
        if ($id === (int)(Auth::user()['id'] ?? 0)) {
            flash('error', __('Cannot delete self'));
        } else {
            DB::q('DELETE FROM users WHERE id = :i', ['i' => $id]);
            flash('notice', __('User deleted'));
        }
        redirect('/users');
    }
}
