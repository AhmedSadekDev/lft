@extends('layouts.admin')
@section('content')
<div class="container-fluid lft-simple-page">
    <div class="alert alert-warning">
        جداول متابعة أصول السيارات ناقصة على قاعدة البيانات.
        طبّق ملف <code>docs/sql/2026-12-25-fleet-assets-module.sql</code>
        وبعده ملف <code>docs/sql/2026-12-25-fleet-assets-fixes.sql</code>
        ثم أعد فتح الصفحة.
        لا تستخدم <code>php artisan migrate</code>.
    </div>
</div>
@endsection
