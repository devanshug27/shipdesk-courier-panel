<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\DB;
use App\Core\Request;
use App\Core\View;

final class AuthController extends Controller
{
    public function loginForm(Request $r, array $p): string
    {
        if (Auth::user()) {
            redirect('/');
        }
        return View::render('auth/login', ['title' => 'Login'], '');
    }

    public function login(Request $r, array $p): string
    {
        if (Auth::attempt($r->str('email'), (string) $r->post('password', ''))) {
            redirect('/');
        }
        flash('error', 'Incorrect email or password.');
        return View::render('auth/login', ['title' => 'Login', 'email' => $r->str('email')], '');
    }

    public function logout(Request $r, array $p): void
    {
        Auth::logout();
        redirect('/login');
    }

    public function passwordForm(Request $r, array $p): string
    {
        return $this->view('auth/password', ['title' => 'Change password']);
    }

    public function password(Request $r, array $p): void
    {
        $u = DB::one('SELECT * FROM users WHERE id = ?', [Auth::id()]);
        $new = (string) $r->post('new_password', '');
        if (!password_verify((string) $r->post('current_password', ''), $u['password_hash'])) {
            flash('error', 'Current password is incorrect.');
        } elseif (strlen($new) < 10) {
            flash('error', 'The new password must be at least 10 characters.');
        } elseif ($new !== (string) $r->post('confirm_password', '')) {
            flash('error', 'New password and confirmation do not match.');
        } else {
            DB::update('users', ['password_hash' => password_hash($new, PASSWORD_DEFAULT)], 'id = ?', [$u['id']]);
            audit('user.password', 'self');
            flash('success', 'Password changed.');
        }
        redirect('/account/password');
    }
}
