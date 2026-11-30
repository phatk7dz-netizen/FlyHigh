<?php
declare(strict_types=1);
require_once __DIR__ . '/../Models/User.php';
final class AuthController
{
    public function showLogin(): void { view('auth/login'); }
    public function showRegister(): void { view('auth/register'); }
    public function login(): void { verify_csrf(); $user=(new User(Database::connection()))->findByEmail(trim((string)($_POST['email']??''))); if(!$user||!password_verify((string)($_POST['password']??''),(string)$user['password'])) redirect('/login?error=invalid'); session_regenerate_id(true); $_SESSION['user']=['id'=>$user['id'],'name'=>$user['full_name']??$user['name']??'','role'=>strtolower((string)($user['role']??'customer'))]; redirect($_SESSION['user']['role']==='admin'?'/admin/dashboard':'/tours'); }
    public function register(): void { verify_csrf(); $name=trim((string)($_POST['name']??'')); $email=trim((string)($_POST['email']??'')); $password=(string)($_POST['password']??''); if($name===''||!filter_var($email,FILTER_VALIDATE_EMAIL)||strlen($password)<8) redirect('/register?error=invalid'); try{(new User(Database::connection()))->create($name,$email,$password);}catch(PDOException){redirect('/register?error=email_exists');} redirect('/login?registered=1'); }
    public function logout(): void { verify_csrf(); $_SESSION=[]; session_destroy(); redirect('/'); }
}
