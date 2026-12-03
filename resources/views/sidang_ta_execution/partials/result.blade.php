@php
    $executionCancelled = in_array($info['scheduling_state'] ?? null, ['cancelled', 'rejected'], true);
    $canReschedule = ($showCurrentStatus ?? false) && $registration->status === 'approved';
    $outcome = $executionCancelled ? 'pending' : ($info['result_status'] ?? 'pending');
    $badgeState = match (true) {
        $executionCancelled && !$canReschedule => 'cancelled',
        $outcome === 'passed' => 'approved',
        $outcome === 'failed' => 'rejected',
        default => 'pending',
    };
    $label = $executionCancelled ? ($canReschedule ? \App\Services\SidangTaExecutionQuery::STATUSES['unassigned'] : 'Dibatalkan')
        : ($info['result_label'] ?? 'Belum ada hasil');
@endphp
<x-status-badge :status="$badgeState" :label="$label" class="gap-1">
    @if(($showIcon ?? false) && $outcome === 'passed')
        <svg aria-hidden="true" class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="m5 12 4 4L19 6"/></svg>
    @elseif(($showIcon ?? false) && $outcome === 'failed')
        <svg aria-hidden="true" class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" d="m6 6 12 12M18 6 6 18"/></svg>
    @endif
</x-status-badge>
