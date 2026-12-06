<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\DB;
use App\Core\Request;
use App\Services\Settings;

final class SettingsController extends Controller
{
    private const KEYS = [
        'company_name', 'gst_pct', 'rates_include_gst', 'auto_assign_mode', 'cod_remit_days',
        'sla_pickup_hours', 'sla_transit_hours', 'sla_ndr_hours', 'sla_rto_days', 'low_balance_alert', 'ewaybill_threshold',
    ];

    public function general(Request $r, array $p): string
    {
        return $this->view('settings/general', ['title' => 'Settings', 's' => array_combine(self::KEYS, array_map([Settings::class, 'get'], self::KEYS))]);
    }

    public function saveGeneral(Request $r, array $p): void
    {
        foreach (self::KEYS as $k) {
            $v = $r->str($k);
            if ($k === 'auto_assign_mode') {
                $v = $v === 'priority' ? 'priority' : 'cheapest';
            } elseif ($k === 'rates_include_gst') {
                $v = $r->post($k) ? '1' : '0';
            } elseif ($k === 'company_name') {
                $v = mb_substr($v, 0, 120);
            } else {
                $v = (string) max(0, (float) $v);
            }
            Settings::set($k, $v);
        }
        audit('settings.save');
        flash('success', 'Settings saved.');
        redirect('/settings');
    }

    public function users(Request $r, array $p): string
    {
        return $this->view('settings/users', [
            'title' => 'Users', 'rows' => DB::all('SELECT * FROM users ORDER BY id'), 'roles' => Auth::roles(), 'me' => Auth::id(),
        ]);
    }

    public function userAdd(Request $r, array $p): void
    {
        $email = strtolower($r->str('email'));
        $pw = (string) $r->post('password', '');
        $role = array_key_exists($r->str('role'), Auth::roles()) ? $r->str('role') : 'ops';
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || $r->str('name') === '' || strlen($pw) < 10) {
            flash('error', 'Enter a name, a valid email and a password of at least 10 characters.');
            redirect('/settings/users');
        }
        if (DB::val('SELECT COUNT(1) FROM users WHERE email = ?', [$email])) {
            flash('error', 'A user with this email already exists.');
            redirect('/settings/users');
        }
        DB::insert('users', [
            'name' => mb_substr($r->str('name'), 0, 120), 'email' => $email, 'password_hash' => password_hash($pw, PASSWORD_DEFAULT),
            'role' => $role, 'active' => 1, 'created_at' => now(),
        ]);
        audit('user.add', "$email $role");
        flash('success', 'User created.');
        redirect('/settings/users');
    }

    public function userUpdate(Request $r, array $p): void
    {
        $id = (int) $p['id'];
        $u = DB::one('SELECT * FROM users WHERE id = ?', [$id]);
        if (!$u) {
            redirect('/settings/users');
        }
        $upd = [];
        $role = $r->str('role');
        if ($role !== '' && array_key_exists($role, Auth::roles()) && $id !== Auth::id()) {
            $upd['role'] = $role;
        }
        if ($r->post('toggle') && $id !== Auth::id()) {
            $upd['active'] = 1 - (int) $u['active'];
        }
        $pw = (string) $r->post('password', '');
        if ($pw !== '') {
            if (strlen($pw) < 10) {
                flash('error', 'The password must be at least 10 characters.');
                redirect('/settings/users');
            }
            $upd['password_hash'] = password_hash($pw, PASSWORD_DEFAULT);
        }
        if ($upd) {
            DB::update('users', $upd, 'id = ?', [$id]);
            audit('user.update', $u['email'] . ' ' . implode(',', array_keys($upd)));
            flash('success', 'User updated.');
        }
        redirect('/settings/users');
    }

    public function audit(Request $r, array $p): string
    {
        return $this->view('settings/audit', [
            'title' => 'Activity Log',
            'rows' => DB::all('SELECT a.*, u.name FROM audit_log a LEFT JOIN users u ON u.id = a.user_id ORDER BY a.id DESC LIMIT 300'),
        ]);
    }
}
