@php
    $resultStatus = match($registration->execution_result) {
        'passed' => 'approved',
        'failed' => 'rejected',
        default => 'pending',
    };
@endphp
<x-status-badge :status="$resultStatus" :label="$resultLabels[$registration->execution_result] ?? 'Pending'" />
@if($registration->execution_result === 'pending' && isset($pendingLabels[$registration->execution_pending_reason]))
    <p class="mt-1 text-xs text-slate-600">{{ $pendingLabels[$registration->execution_pending_reason] }}</p>
@endif
