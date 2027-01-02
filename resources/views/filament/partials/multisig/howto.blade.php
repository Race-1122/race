<x-filament::section class="mb-4">
    <x-slot name="heading">{{ __('Kaise chalega (3-of-5)') }}</x-slot>
    <x-slot name="description">{{ __('Har page par TokenPocket / MetaMask DApp browser — BSC chain 56. Ek wallet akela poora flow nahi kar sakta.') }}</x-slot>

    <div class="overflow-x-auto">
        <table class="fi-ta-table w-full text-sm mb-4">
            <thead>
                <tr class="fi-ta-header-row">
                    <th class="fi-ta-header-cell text-start">{{ __('Step') }}</th>
                    <th class="fi-ta-header-cell text-start">{{ __('Kaun / kitni baar') }}</th>
                    <th class="fi-ta-header-cell text-start">{{ __('Kya hota hai') }}</th>
                </tr>
            </thead>
            <tbody>
                <tr class="fi-ta-row">
                    <td class="fi-ta-cell font-semibold">1. Submit</td>
                    <td class="fi-ta-cell">{{ __('Signer A — sirf 1 baar') }}</td>
                    <td class="fi-ta-cell">{{ __('Nayi Op id — auto 1/3. Dubara Submit mat dabao.') }}</td>
                </tr>
                <tr class="fi-ta-row">
                    <td class="fi-ta-cell font-semibold">2. Confirm</td>
                    <td class="fi-ta-cell">{{ __('Signer B + C (alag wallets)') }}</td>
                    <td class="fi-ta-cell">{{ __('Wahi Op id · har wallet ek baar · 3/3 = Execute ready') }}</td>
                </tr>
                <tr class="fi-ta-row">
                    <td class="fi-ta-cell font-semibold">3. Execute</td>
                    <td class="fi-ta-cell">{{ __('Jab 3/3 ho') }}</td>
                    <td class="fi-ta-cell">{{ __('Pehle Execute = chain error “need 3”.') }}</td>
                </tr>
            </tbody>
        </table>
    </div>

    <p class="text-sm text-danger-600 dark:text-danger-400 mb-3">
        {{ __('Neeche jo button yellow highlight hai — abhi wahi dabao. Guide har click ke baad update hoti hai.') }}
    </p>

    <p class="text-xs font-medium text-gray-500 dark:text-gray-400 mb-1">{{ __('Approved signers (3 in 5)') }}</p>
    <ul class="text-xs font-mono space-y-1 select-all">
        @foreach ($signers ?? [] as $s)
            <li>{{ $s }}</li>
        @endforeach
    </ul>
</x-filament::section>