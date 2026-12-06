<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Auth;
use App\DB;

final class UsersController
{
    private const PERMISSIONS = [
        'dashboard.view'=>'Дашборд', 'catalog.view'=>'Перегляд каталогу', 'catalog.edit'=>'Редагування товарів',
        'suppliers.view'=>'Перегляд постачальників', 'suppliers.manage'=>'Керування постачальниками',
        'pricing.manage'=>'Правила цін', 'export.view'=>'Перегляд експорту', 'export.manage'=>'Створення експорту',
        'quality.view'=>'Якість даних', 'inventory.view'=>'Залишки та маржа',
    ];

    public function __construct(private array $config) {}

    public function index(): void
    {
        Auth::requireAdmin();
        $users = DB::fetchAll('SELECT id,login,email,first_name,last_name,role,full_name,is_active,created_at,permissions FROM users WHERE org_id=:org ORDER BY id', ['org'=>(int)(Auth::user()['org_id'] ?? 0)]);
        foreach ($users as &$u) $u['permissions'] = $u['permissions'] ? (json_decode((string)$u['permissions'], true) ?: []) : null;
        unset($u);
        $invites = DB::fetchAll('SELECT id,COALESCE(email,login) AS email,role,expires_at,created_at FROM team_invitations WHERE org_id=:org AND accepted_at IS NULL AND revoked_at IS NULL AND expires_at>NOW() ORDER BY id DESC', ['org'=>(int)(Auth::user()['org_id'] ?? 0)]);
        $stats=[];
        foreach (DB::fetchAll("SELECT user_id,COUNT(*) AS actions_30d,MAX(created_at) AS last_activity,SUM(action='product_draft_create') AS drafts_30d FROM audit_logs WHERE created_at>=DATE_SUB(NOW(),INTERVAL 30 DAY) AND action IN ('product_update','product_draft_create','product_params_update','product_images_update','product_translations_update','product_auto_translate','preferred_offer_update') GROUP BY user_id") as $row) $stats[(int)$row['user_id']]=$row;
        $inviteUrl=$_SESSION['new_invite_url']??null; unset($_SESSION['new_invite_url']);
        echo view('users/index', ['app_name'=>$this->config['app_name'],'user'=>Auth::user(),'users'=>$users,'invites'=>$invites,'stats'=>$stats,'permissionLabels'=>self::PERMISSIONS,'inviteUrl'=>$inviteUrl,'notice'=>flash('notice'),'error'=>flash('error')]);
    }

    public function create(): void
    {
        Auth::requireAdmin(); csrf_check();
        $email = mb_strtolower(trim((string)($_POST['email'] ?? '')));
        $role = (($_POST['role'] ?? '') === 'admin' && (Auth::user()['role'] ?? '') === 'owner') ? 'admin' : 'manager';
        $org = (int)(Auth::user()['org_id'] ?? 0);
        $permissions = array_values(array_intersect(array_keys(self::PERMISSIONS), (array)($_POST['permissions'] ?? [])));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email)>190 || !$org) { flash('error','Вкажіть коректну електронну адресу.'); redirect('/users'); }
        if ($role === 'admin') $permissions = [];
        if (DB::fetch('SELECT id FROM users WHERE email=:email OR login=:login', ['email'=>$email,'login'=>$email]) || DB::fetch('SELECT id FROM team_invitations WHERE email=:email AND accepted_at IS NULL AND revoked_at IS NULL AND expires_at>NOW()', ['email'=>$email])) { flash('error','Для цієї адреси вже є акаунт або активне запрошення.'); redirect('/users'); }
        $token = bin2hex(random_bytes(32));
        DB::insert('team_invitations', ['org_id'=>$org,'login'=>null,'email'=>$email,'role'=>$role,'permissions'=>json_encode($permissions),'token_hash'=>hash('sha256',$token),'invited_by'=>(int)Auth::user()['id'],'expires_at'=>date('Y-m-d H:i:s',time()+7*86400)]);
        $_SESSION['new_invite_url'] = base_url('/invite/'.$token);
        flash('notice','Запрошення створено. Скопіюйте посилання нижче та надішліть учаснику. Воно діє 7 днів.');
        redirect('/users');
    }

    public function update(array $args): void
    {
        Auth::requireAdmin(); csrf_check();
        $id=(int)$args['id']; $me=Auth::user();
        $target=DB::fetch('SELECT id,role FROM users WHERE id=:id AND org_id=:org',['id'=>$id,'org'=>(int)$me['org_id']]);
        if (!$target || $target['role']==='owner' || ($id===(int)$me['id']) || ($target['role']==='admin' && $me['role']!=='owner')) { flash('error','Цього учасника не можна змінити з вашою роллю.'); redirect('/users'); }
        $role = (($_POST['role'] ?? '')==='admin' && $me['role']==='owner') ? 'admin' : 'manager';
        $data=['full_name'=>mb_substr(trim((string)($_POST['full_name']??'')),0,120) ?: null,'is_active'=>!empty($_POST['is_active'])?1:0,'role'=>$role];
        $data['permissions']=$role==='admin' ? null : json_encode(array_values(array_intersect(array_keys(self::PERMISSIONS),(array)($_POST['permissions']??[]))));
        DB::update('users',$data,'id=:id AND org_id=:org',['id'=>$id,'org'=>(int)$me['org_id']]);
        flash('notice','Права та дані учасника збережено.'); redirect('/users');
    }

    public function delete(array $args): void
    {
        Auth::requireAdmin(); csrf_check();
        $this->deactivate((int)$args['id']); redirect('/users');
    }

    public function revokeInvite(array $args): void
    {
        Auth::requireAdmin(); csrf_check();
        DB::q('UPDATE team_invitations SET revoked_at=NOW() WHERE id=:id AND org_id=:org AND accepted_at IS NULL AND revoked_at IS NULL', ['id'=>(int)$args['id'],'org'=>(int)(Auth::user()['org_id']??0)]);
        flash('notice','Запрошення відкликано.'); redirect('/users');
    }

    private function deactivate(int $id): void
    {
        $me=Auth::user(); $target=DB::fetch('SELECT id,role FROM users WHERE id=:id AND org_id=:org',['id'=>$id,'org'=>(int)$me['org_id']]);
        if (!$target || $target['role']==='owner' || $id===(int)$me['id'] || ($target['role']==='admin' && $me['role']!=='owner')) { flash('error','Цього учасника не можна деактивувати.'); return; }
        DB::q('UPDATE users SET is_active=0 WHERE id=:id AND org_id=:org',['id'=>$id,'org'=>(int)$me['org_id']]);
        flash('notice','Доступ учасника вимкнено.');
    }

    public function accept(array $args): void
    {
        if (Auth::check()) { Auth::logout(); }
        $token=(string)($args['token']??''); $invite=$this->findInvite($token);
        if (!$invite) { http_response_code(404); echo 'Посилання недійсне або його строк дії минув.'; return; }
        if (($_SERVER['REQUEST_METHOD']??'GET')==='POST') {
            csrf_check();
            $login=trim((string)($_POST['login']??''));
            $email=mb_strtolower(trim((string)($_POST['email']??'')));
            $first=trim((string)($_POST['first_name']??''));
            $last=trim((string)($_POST['last_name']??''));
            $password=(string)($_POST['password']??'');
            if (!preg_match('/^[A-Za-z0-9._-]{3,64}$/',$login)) { flash('error','Логін: від 3 до 64 символів, латинські літери, цифри, крапка, дефіс або підкреслення.'); redirect('/invite/'.$token); }
            if (!filter_var($email,FILTER_VALIDATE_EMAIL) || mb_strlen($email)>190 || ($invite['email'] && !hash_equals(mb_strtolower($invite['email']),$email))) { flash('error','Вкажіть ту саму електронну адресу, на яку створено запрошення.'); redirect('/invite/'.$token); }
            if ($first==='' || $last==='' || mb_strlen($first)>80 || mb_strlen($last)>80) { flash('error','Вкажіть ім’я та прізвище (до 80 символів кожне).'); redirect('/invite/'.$token); }
            if (strlen($password)<10) { flash('error','Пароль має містити щонайменше 10 символів.'); redirect('/invite/'.$token); }
            if (DB::fetch('SELECT id FROM users WHERE login=:login OR email=:email',['login'=>$login,'email'=>$email])) { flash('error','Цей логін або email вже використовується. Оберіть інший логін.'); redirect('/invite/'.$token); }
            try {
                DB::tx(function() use($invite,$password,$login,$email,$first,$last): void {
                    DB::insert('users',['org_id'=>(int)$invite['org_id'],'login'=>$login,'email'=>$email,'first_name'=>$first,'last_name'=>$last,'password_hash'=>password_hash($password,PASSWORD_DEFAULT),'role'=>$invite['role'],'permissions'=>$invite['role']==='admin'?null:$invite['permissions'],'full_name'=>mb_substr($first.' '.$last,0,120),'is_active'=>1]);
                    DB::q('UPDATE team_invitations SET accepted_at=NOW() WHERE id=:id AND accepted_at IS NULL',['id'=>(int)$invite['id']]);
                });
                flash('notice','Акаунт створено. Увійдіть з логіном та паролем.'); redirect('/login');
            } catch(\Throwable $e) { flash('error','Не вдалося створити акаунт: перевірте, чи логін та email вільні.'); redirect('/invite/'.$token); }
        }
        echo view('users/accept_invite',['invite'=>$invite,'error'=>flash('error')],null);
    }

    private function findInvite(string $token): ?array
    {
        if (!preg_match('/^[a-f0-9]{64}$/',$token)) return null;
        return DB::fetch('SELECT id,org_id,COALESCE(email,login) AS email,role,permissions FROM team_invitations WHERE token_hash=:hash AND accepted_at IS NULL AND revoked_at IS NULL AND expires_at>NOW()',['hash'=>hash('sha256',$token)]);
    }
}
