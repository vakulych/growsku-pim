<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Auth;

final class AuthController
{
    public function __construct(private array $config) {}

    public function showLogin(): void
    {
        if (Auth::check()) { redirect('/'); }
        echo view('auth/login', [
            'app_name' => $this->config['app_name'],
            'error'    => flash('error'),
            'return'   => $_GET['r'] ?? '/',
        ], null);
    }

    public function doLogin(): void
    {
        csrf_check();
        $login = trim((string)($_POST['login'] ?? ''));
        $pass  = (string)($_POST['password'] ?? '');
        $r     = $_POST['r'] ?? '/';
        if (Auth::attempt($login, $pass)) {
            redirect($r ?: '/');
        }
        flash('error', __('Invalid login or password'));
        redirect('/login?r=' . urlencode($r));
    }

    public function logout(): void
    {
        Auth::logout();
        redirect('/login');
    }
}
