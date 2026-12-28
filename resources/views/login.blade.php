<!doctype html>
<html lang="vi"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Đăng nhập · English Companion</title>@if(is_file(public_path('build/manifest.json')) || is_file(public_path('hot')))
@vite('public/companion.css')
@else
<link rel="stylesheet" href="/companion.css">
@endif</head>
<body class="login"><form method="post" action="/login" class="card stack">
@csrf
<p class="brand">English Companion</p><h1>Đăng nhập</h1>
@foreach($errors->all() as $error)<p role="alert">{{ $error }}</p>@endforeach
<label>Email <input type="email" name="email" value="{{ old('email') }}" required autocomplete="username"></label>
<label>Mật khẩu <input type="password" name="password" required autocomplete="current-password"></label>
<button class="primary">Đăng nhập</button>
</form></body></html>
