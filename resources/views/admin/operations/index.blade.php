{{-- filePath: resources/views/admin/operations/index.blade.php --}}
@extends('layouts.operations')

@section('content')
    <script>
        window.OperationsCurrencies = @json($activeCurrencies);
        // UI hint only: the server still enforces main_admin on every refund endpoint.
        window.OperationsCanRefund = @json(Gate::allows('finance.refund'));
    </script>
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-6">

        @include('admin.operations.partials.sidebar')

        <div class="lg:col-span-9 space-y-6">

            @include('admin.operations.partials.quick-stats-widget')

            <div id="tab-content-container" class="transition-all duration-300">
                @include('admin.operations.partials.main-content-loader')
            </div>

        </div>
    </div>

    <template id="tpl-clients">
        @include('admin.operations.partials.tab-clients')
    </template>
    <template id="tpl-store">
        @include('admin.operations.partials.tab-store')
    </template>
    <template id="tpl-finance">
        @include('admin.operations.partials.tab-finance')
    </template>
    <template id="tpl-classes">
        @include('admin.operations.partials.tab-classes')
    </template>
    <template id="tpl-notifications">
        @include('admin.operations.partials.tab-notifications')
    </template>
    <template id="tpl-approvals">
        @include('admin.operations.partials.tab-approvals')
    </template>
    <template id="tpl-overview">
        @include('admin.operations.partials.tab-overview')
    </template>
    @can('finance.view-reports')
        <template id="tpl-reports">
            @include('admin.operations.partials.tab-reports')
        </template>
    @endcan
    <template id="tpl-records">
        @include('admin.operations.partials.tab-records')
    </template>
    @can('settings.manage')
        <template id="tpl-settings">
            @include('admin.operations.partials.tab-settings')
        </template>
    @endcan
    @can('testimonials.manage')
        <template id="tpl-testimonials">
            @include('admin.operations.partials.tab-testimonials')
        </template>
    @endcan
@endsection
