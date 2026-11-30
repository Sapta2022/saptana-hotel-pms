<div style="display:flex;gap:8px;flex-wrap:wrap;margin-top:8px">
    @if ($r->status === 'pending')
        <form method="post" action="{{ route('admin.reservations.confirm', $r) }}">@csrf<button class="btn sm" type="submit">Confirm</button></form>
    @endif
    @if (in_array($r->status, ['pending','confirmed']))
        <form method="post" action="{{ route('admin.reservations.noshow', $r) }}" data-confirm="Mark as no-show?">@csrf<button class="btn sm ghost" type="submit">No-show</button></form>
        <form method="post" action="{{ route('admin.reservations.cancel', $r) }}" data-confirm="Cancel this booking?">@csrf<button class="btn sm danger" type="submit">Cancel</button></form>
    @endif
    @stack('action-buttons')
</div>
