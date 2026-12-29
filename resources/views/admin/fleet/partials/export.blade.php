<div class="d-flex flex-wrap align-items-center {{ $class ?? 'mb-4' }}" style="gap: 8px;">
    <a class="btn btn-sm btn-success" href="{{ route($route, ($params ?? []) + ['format' => 'excel']) }}">
        <i class="fas fa-file-excel"></i> تصدير Excel
    </a>
    <a class="btn btn-sm btn-danger" href="{{ route($route, ($params ?? []) + ['format' => 'pdf']) }}">
        <i class="fas fa-file-pdf"></i> تصدير PDF
    </a>
</div>
