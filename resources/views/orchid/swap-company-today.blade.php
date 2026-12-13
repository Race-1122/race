<div class="mb-3">
    <h5 class="mb-1">{{ __('Today') }} · {{ $swap_today_label }}</h5>
    <p class="mb-0">
        {{ __('USDT into company (buy) $:in · USDT out of company (sell) $:out · Net $:net', [
            'in' => $swap_company_buy,
            'out' => $swap_company_sell,
            'net' => $swap_company_net,
        ]) }}
    </p>
    <p class="small text-muted mb-0">{{ __('A member buy adds USDT to the company. A member sell pays USDT out of the company. The company ledger updates as soon as the swap is recorded.') }}</p>
</div>
