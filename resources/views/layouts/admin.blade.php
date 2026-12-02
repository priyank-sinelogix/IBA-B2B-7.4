<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>@yield('title', 'Dashboard') | IBA Partner Portal</title>
    <link rel="icon" href="{{ asset('images/site/favicon_icon.png') }}">

    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@fortawesome/fontawesome-free@6.4.0/css/all.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/admin-lte@3.2/dist/css/adminlte.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/overlayscrollbars@1.13.1/css/OverlayScrollbars.min.css">

    <style>
        :root{
            --iba-navy:#0f2a4a;
            --iba-teal:#0fb98a;
        }
        .brand-link{ background:#fff; border-bottom:1px solid #eef0f2; display:flex; align-items:center; gap:10px; }
        .brand-text{ color:var(--iba-navy); font-weight:800; letter-spacing:.5px; }
        .brand-image-sewgo{ height:35px; width:auto; }
        .main-sidebar{ background:#fff; }
        .nav-sidebar .nav-link.active{ background:#eaf6ff; color:var(--iba-navy); border-radius:8px; font-weight:600; }
        .nav-sidebar .nav-link{ color:#4a5568; border-radius:8px; margin-bottom:2px; }
        .small-box{ border-radius:14px; box-shadow:0 1px 4px rgba(0,0,0,.06); }
        .card{ border-radius:14px; border:1px solid #eef0f2; box-shadow:0 1px 4px rgba(0,0,0,.04); }
        .card-header{ border-radius:14px 14px 0 0 !important; background:#fff; }
        .badge-pending{ background:#fff3cd; color:#8a6d00; }
        .badge-approved{ background:#d7f7ea; color:#0a7a52; }
        .badge-changes{ background:#ffe3d9; color:#b34700; }
        .badge-pca{ background:#e0e7ff; color:#3730a3; }
        .badge-replied{ background:#dbeafe; color:#1e40af; }
        .btn-iba{ background:var(--iba-navy); color:#fff; }
        .btn-iba:hover{ background:#0b1f38; color:#fff; }
        .navbar-white{ border-bottom:1px solid #eef0f2; }
        table.table thead th{ position:relative; }
        table.table thead th:not(.no-sort){ cursor:pointer; user-select:none; }
        table.table thead th:not(.no-sort):hover{ background:#f2f4f7; }
        table.table thead th[data-sort-dir="asc"]::after{ content:' \25B2'; font-size:.7em; }
        table.table thead th[data-sort-dir="desc"]::after{ content:' \25BC'; font-size:.7em; }
        /* Plain <select class="form-control"> filters (per-page, status, etc.) looked like a
           bare native dropdown. Custom arrow + matching teal focus ring, same as the admin panel. */
        select.form-control{
            appearance: none; -webkit-appearance: none; -moz-appearance: none;
            background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='14' height='14' viewBox='0 0 24 24' fill='none' stroke='%23495057' stroke-width='2.5' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpolyline points='6 9 12 15 18 9'/%3E%3C/svg%3E");
            background-repeat: no-repeat;
            background-position: right .65rem center;
            background-size: 14px 14px;
            padding-right: 2rem !important;
        }
        .form-control:focus{
            border-color: var(--iba-teal);
            box-shadow: 0 0 0 .2rem rgba(15,185,138,.15);
        }
    </style>
    @stack('styles')
</head>
<body class="hold-transition sidebar-mini layout-fixed">
<div class="wrapper">

    <!-- Topbar -->
    <nav class="main-header navbar navbar-expand navbar-white navbar-light">
        <ul class="navbar-nav">
            <li class="nav-item"><a class="nav-link" data-widget="pushmenu" href="#"><i class="fas fa-bars"></i></a></li>
            <li class="nav-item d-none d-sm-inline-block">
                <span class="nav-link"><i class="fas fa-building mr-1"></i> {{ auth()->user()->company->name ?? 'Oceanic Apparel Ltd.' }}</span>
            </li>
        </ul>
        <ul class="navbar-nav ml-auto">
            <li class="nav-item"><a class="nav-link" href="#"><i class="far fa-bell"></i></a></li>
            <li class="nav-item dropdown">
                <a class="nav-link" data-toggle="dropdown" href="#">
                    <i class="far fa-user-circle mr-1"></i> {{ auth()->user()->name ?? 'Alex Kumar' }}
                </a>
                <div class="dropdown-menu dropdown-menu-right">
                    <a href="#" class="dropdown-item">Profile</a>
                    <a href="{{ url('/change-password') }}" class="dropdown-item">Change Password</a>
                    <div class="dropdown-divider"></div>
                    <form method="POST" action="{{ url('/logout') }}">@csrf
                        <button class="dropdown-item">Logout</button>
                    </form>
                </div>
            </li>
        </ul>
    </nav>

    <!-- Sidebar -->
    <aside class="main-sidebar sidebar-light-primary elevation-1">
        <a href="{{ url('/dashboard') }}" class="brand-link">
            <img src="{{ asset('images/site/logo.png') }}" alt="Sewgo" class="brand-image-sewgo">
            <span class="brand-text">IBA <small class="d-block text-muted" style="font-size:.6rem;letter-spacing:2px;">JUST IN TIME GARMENTS</small></span>
        </a>
        <div class="sidebar">
            <nav class="mt-3">
                <ul class="nav nav-pills nav-sidebar flex-column" data-widget="treeview" role="menu">
                    <li class="nav-item">
                        <a href="{{ url('/dashboard') }}" class="nav-link {{ request()->is('dashboard') ? 'active' : '' }}">
                            <i class="nav-icon fas fa-th-large"></i><p>Dashboard</p>
                        </a>
                    </li>
                    <li class="nav-item">
                        <a href="{{ url('/sample-requests') }}" class="nav-link {{ request()->is('sample-requests*') ? 'active' : '' }}">
                            <i class="nav-icon fas fa-plus-circle"></i><p>New Sample Requests</p>
                        </a>
                    </li>
                    <li class="nav-item">
                        <a href="{{ url('/samples') }}" class="nav-link {{ request()->is('samples*') ? 'active' : '' }}">
                            <i class="nav-icon fas fa-tshirt"></i><p>Sampling
                                @php
                                    $unreadSampleCommentCount = auth()->user() ? \App\Models\Sample::where('company_id', auth()->user()->company_id)->hasUnreadAdminComment()->count() : 0;
                                @endphp
                                @if($unreadSampleCommentCount > 0)
                                    <span class="badge badge-danger right">{{ $unreadSampleCommentCount }}</span>
                                @endif
                            </p>
                        </a>
                    </li>
                    <!-- <li class="nav-item">
                        <a href="{{ url('/samples?status=pending') }}" class="nav-link">
                            <i class="nav-icon fas fa-check-circle"></i><p>Approvals</p>
                        </a>
                    </li> -->
                    <li class="nav-item">
                        <a href="{{ url('/orders') }}" class="nav-link {{ request()->is('orders*') ? 'active' : '' }}">
                            <i class="nav-icon fas fa-box"></i><p>Orders</p>
                        </a>
                    </li>
                    <li class="nav-item">
                        <a href="{{ url('/shipments') }}" class="nav-link {{ request()->is('shipments*') ? 'active' : '' }}">
                            <i class="nav-icon fas fa-truck"></i><p>Shipments</p>
                        </a>
                    </li>
                    <li class="nav-item">
                        <a href="{{ url('/shipping-rates') }}" class="nav-link {{ request()->is('shipping-rates*') ? 'active' : '' }}">
                            <i class="nav-icon fas fa-ship"></i><p>Shipping Rates</p>
                        </a>
                    </li>
                    <li class="nav-item">
                        <a href="{{ url('/design-library') }}" class="nav-link {{ request()->is('design-library*') ? 'active' : '' }}">
                            <i class="nav-icon fas fa-swatchbook"></i><p>Design &amp; Fabric Library</p>
                        </a>
                    </li>
                    <li class="nav-item">
                        <a href="{{ url('/finance') }}" class="nav-link {{ request()->is('finance*') ? 'active' : '' }}">
                            <i class="nav-icon fas fa-dollar-sign"></i><p>Finance</p>
                        </a>
                    </li>
                    <li class="nav-item">
                        <a href="{{ url('/messages') }}" class="nav-link {{ request()->is('messages*') ? 'active' : '' }}">
                            <i class="nav-icon fas fa-comment-dots"></i><p>Messages
                                @php
                                    $unreadMessageCount = auth()->user() ? \App\Models\Message::where('company_id', auth()->user()->company_id)
                                        ->where('is_read', false)
                                        ->whereHas('sender', function ($q) { $q->whereIn('role', ['admin', 'super_admin']); })
                                        ->count() : 0;
                                @endphp
                                @if($unreadMessageCount > 0)
                                    <span class="badge badge-danger right">{{ $unreadMessageCount }}</span>
                                @endif
                            </p>
                        </a>
                    </li>
                    <li class="nav-item">
                        <a href="{{ url('/branding-assets') }}" class="nav-link {{ request()->is('branding-assets*') ? 'active' : '' }}">
                            <i class="nav-icon fas fa-tags"></i><p>Branding & Labels
                                @php
                                    $unreadAssetCommentCount = auth()->user() ? \App\Models\BrandingAsset::where('company_id', auth()->user()->company_id)->hasUnreadAdminComment()->count() : 0;
                                @endphp
                                @if($unreadAssetCommentCount > 0)
                                    <span class="badge badge-danger right">{{ $unreadAssetCommentCount }}</span>
                                @endif
                            </p>
                        </a>
                    </li>
                </ul>
            </nav>
        </div>
    </aside>

    <!-- Content -->
    <div class="content-wrapper" style="background:#f7f8fa;">
        <div class="content-header">
            <div class="container-fluid">
                <div class="row mb-2">
                    <div class="col-sm-6"><h1 class="m-0">@yield('title')</h1></div>
                </div>
            </div>
        </div>
        <section class="content">
            <div class="container-fluid">
                @if(session('success'))
                    <div class="alert alert-success">{{ session('success') }}</div>
                @endif
                @yield('content')
            </div>
        </section>
    </div>

    <footer class="main-footer">
        <strong>&copy; {{ date('Y') }} IBA Just In Time Garments.</strong> Partner Portal
    </footer>
</div>

@include('partials.image-lightbox')
@include('partials.multi-image-picker')

<script src="https://cdn.jsdelivr.net/npm/jquery@3.6.0/dist/jquery.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@4.6.2/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/admin-lte@3.2/dist/js/adminlte.min.js"></script>
<script src="{{ asset('js/admin/table-sort.js') }}"></script>
@stack('scripts')
</body>
</html>
