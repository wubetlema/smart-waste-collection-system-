<?php

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Guard;
use Laravel\Sanctum\PersonalAccessToken;

app()->instance('request', Request::create('/', 'GET'));
$user = User::create([
    'first_name' => 'A',
    'last_name' => 'B',
    'email' => 'probe1@example.test',
    'role' => 'citizen',
    'password' => Hash::make('CorrectPass123'),
    'status' => 'active',
]);
$token = $user->createToken('probe')->plainTextToken;
PersonalAccessToken::query()->delete();
$req = Request::create('/', 'GET');
$req->headers->set('Authorization', 'Bearer '.$token);
var_dump(app(Guard::class)->__invoke($req));
var_dump(auth()->guard('web')->user());
var_dump(config('sanctum.stateful'));
