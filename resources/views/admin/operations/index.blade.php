@extends('layouts.operations')

@section('content')
    <script>
        window.OperationsCurrencies = @json($activeCurrencies);
        // UI hint only: the server still enforces main_admin on every refund endpoint.
        window.OperationsCanRefund = @json(Gate::allows('finance.refund'));
    </script>
    <div class="shell">
        @include('admin.operations.partials.sidebar')

        <div class="min-w-0 space-y-4 sm:space-y-6">
            @include('admin.operations.partials.quick-stats-widget')
            <div id="tab-content-container" tabindex="-1" class="@container">
                <x-operations.loading />
            </div>
        </div>
    </div>

    {{-- modules/tabs.js shows one of these. A screen the admin may not open has no template. --}}
    @foreach ([
        'schedule' => null, 'clients' => null, 'store' => null, 'finance' => null, 'classes' => null, 'notifications' => null, 'overview' => null, 'records' => null,
        'approvals' => 'finance.approve-expenses', 'reports' => 'finance.view-reports', 'settings' => 'settings.manage', 'testimonials' => 'testimonials.manage',
    ] as $tab => $gate)
        @if ($gate === null || Gate::allows($gate))
            <template id="tpl-{{ $tab }}">@include("admin.operations.partials.tab-{$tab}")</template>
        @endif
    @endforeach
@endsection
