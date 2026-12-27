@props(['network'])
@php($label = \App\Models\CreditCard::NETWORKS[$network] ?? null)
@if ($label)
    <span class="card-network-mark" role="img" aria-label="Bandeira {{ $label }}" title="{{ $label }}">
        @switch($network)
            @case('visa')
                <svg viewBox="0 0 64 36" aria-hidden="true"><text x="32" y="24" text-anchor="middle" fill="#1434cb" font-size="22" font-family="Arial, sans-serif" font-weight="900" font-style="italic">VISA</text></svg>
                @break
            @case('mastercard')
                <svg viewBox="0 0 64 36" aria-hidden="true"><circle cx="25" cy="18" r="13" fill="#eb001b"/><circle cx="39" cy="18" r="13" fill="#f79e1b" fill-opacity=".93"/></svg>
                @break
            @case('elo')
                <svg viewBox="0 0 64 36" aria-hidden="true"><text x="32" y="25" text-anchor="middle" fill="#161616" font-size="27" font-family="Arial, sans-serif" font-weight="700">elo</text><circle cx="10" cy="9" r="2" fill="#00a4e0"/><circle cx="53" cy="10" r="2" fill="#f5bd00"/><circle cx="53" cy="27" r="2" fill="#ef4123"/></svg>
                @break
            @case('amex')
                <svg viewBox="0 0 64 36" aria-hidden="true"><rect x="4" y="3" width="56" height="30" rx="3" fill="#016fd0"/><text x="32" y="16" text-anchor="middle" fill="white" font-size="8" font-family="Arial, sans-serif" font-weight="900">AMERICAN</text><text x="32" y="25" text-anchor="middle" fill="white" font-size="9" font-family="Arial, sans-serif" font-weight="900">EXPRESS</text></svg>
                @break
            @case('hipercard')
                <svg viewBox="0 0 64 36" aria-hidden="true"><text x="32" y="23" text-anchor="middle" fill="#b11124" font-size="12" font-family="Arial, sans-serif" font-weight="900" font-style="italic">Hipercard</text></svg>
                @break
        @endswitch
    </span>
@endif
