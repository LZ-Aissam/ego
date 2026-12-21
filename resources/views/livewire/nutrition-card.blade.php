<div>
    <x-sys.window title="NUTRITION DU JOUR" :index="1">
        @if ($target)
            <div class="flex items-baseline justify-between">
                <p class="sys-label">Protéines</p>
                <p class="sys-num text-lg font-bold {{ $protein >= $target ? 'text-ice' : '' }}">{{ $protein }} / {{ $target }} g</p>
            </div>
            <div class="mt-1.5 h-1.5 bg-white/[.06]"><div class="h-full bg-ice shadow-[0_0_8px_var(--glow-ice)]" style="width: {{ min(100, round($protein / $target * 100)) }}%"></div></div>
            <div class="mt-3 flex flex-wrap gap-2">
                @foreach ([20, 30, 40] as $g)
                    <button type="button" class="sys-chip" wire:click="addProtein({{ $g }})">+{{ $g }} g</button>
                @endforeach
                @if ($canUndo)
                    <button type="button" class="sys-chip text-steel" wire:click="undoProtein">Annuler</button>
                @endif
            </div>
            <form wire:submit="addTyped" class="mt-2 flex items-center gap-2">
                <input type="text" inputmode="numeric" wire:model="grams" class="sys-input sys-num min-w-0 flex-1 text-center" placeholder="Autre (g)" aria-label="Grammes de protéines">
                <button type="submit" class="sys-btn !w-auto !px-5">Ajouter</button>
            </form>
            @error('grams')<p class="mt-1 text-sm text-alert">{{ $message }}</p>@enderror
            <p class="mt-2 text-xs text-mist">
                @if ($protein >= $target) Objectif atteint. @else Encore {{ $target - $protein }} g. @endif
                @if ($streak > 0) · {{ $streak }} {{ $streak === 1 ? 'jour' : 'jours' }} d'affilée @endif
            </p>
            <p class="text-xs text-steel">Repères : 100 g de poulet ≈ 30 g · 3 œufs ≈ 20 g · 1 dose de whey ≈ 25 g · 200 g de skyr ≈ 20 g.</p>
        @else
            <p class="text-sm text-mist">Pèse-toi pour avoir ton objectif de protéines (2 g par kilo).</p>
        @endif

        @if ($tracked)
            <div class="mt-4 flex items-baseline justify-between">
                <p class="sys-label">Compléments</p>
                <p class="sys-num text-xs text-steel">{{ count(array_intersect($tracked, $taken)) }} / {{ count($tracked) }}</p>
            </div>
            @foreach ($tracked as $key)
                @php([$name, $dose] = \App\Models\NutritionLog::SUPPLEMENTS[$key])
                <button type="button" wire:click="check('{{ $key }}')" class="mt-2 flex w-full items-start gap-3 text-left">
                    <span class="mt-0.5 grid h-5 w-5 shrink-0 place-items-center border {{ in_array($key, $taken, true) ? 'border-ice bg-ice text-black' : 'border-white/30' }}">{!! in_array($key, $taken, true) ? '&#10003;' : '' !!}</span>
                    <span><span class="font-semibold {{ in_array($key, $taken, true) ? 'text-ice' : '' }}">{{ $name }}</span><br><span class="text-xs text-steel">{{ $dose }}</span></span>
                </button>
            @endforeach
        @endif

        <button type="button" class="sys-label mt-4 !text-ice" wire:click="$toggle('settings')">{{ $settings ? 'Fermer' : ($tracked ? 'Changer mes compléments' : 'Suivre des compléments') }}</button>
        @if ($settings)
            <div class="mt-2 flex flex-wrap gap-2">
                @foreach (\App\Models\NutritionLog::SUPPLEMENTS as $key => [$name])
                    <button type="button" class="sys-chip {{ in_array($key, $tracked, true) ? 'sys-chip--active' : '' }}" wire:click="toggleTracked('{{ $key }}')">{{ $name }}</button>
                @endforeach
            </div>
            <p class="mt-2 text-xs text-steel">Repères généraux, pas un avis médical. En cas de traitement ou de problème de santé (reins pour la créatine), demande à un médecin ou à un pharmacien.</p>
        @endif
    </x-sys.window>
</div>
