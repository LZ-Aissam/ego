<div class="space-y-5">
    <x-sys.window title="FICHE DU JOUEUR">
        <div class="flex items-center gap-4">
            <span class="grid h-16 w-16 place-items-center text-3xl font-black text-void [clip-path:var(--sys-cut)]" style="background: {{ $user->avatar_color }}; box-shadow: 0 0 24px {{ $user->avatar_color }}">
                {{ mb_strtoupper(mb_substr($user->first_name, 0, 1)) }}
            </span>
            <div>
                <h1 class="text-2xl font-bold">{{ $user->first_name }}</h1>
                <p class="sys-num text-sm text-mist">Niveau {{ $player['level'] }} · Rang {{ $player['rank'] }} · {{ $user->birth_date->age }} ans</p>
                @if ($user->equippedTitleName()) <p class="text-sm text-ice">« {{ $user->equippedTitleName() }} »</p> @endif
            </div>
        </div>
        <x-sys.xp-bar :progress="$player" class="mt-4" />
        <div class="mt-4 grid grid-cols-2 gap-x-5 gap-y-3">
            <x-sys.stat label="FORCE" :value="$stats['force']" />
            <x-sys.stat label="ENDURANCE" :value="$stats['endurance']" />
            <x-sys.stat label="PROGRESSION" :value="$stats['progression']" />
            <x-sys.stat label="RÉGULARITÉ" :value="$stats['regularite']" />
        </div>
        @if ($stats['force'] === null)
            <p class="mt-2 text-xs text-mist">Renseigne ton poids ci-dessous pour mesurer ta FORCE.</p>
        @endif
    </x-sys.window>
    <a href="{{ route('crew.member', $user) }}" class="sys-label block text-right">Voir comme les autres</a>

    <x-sys.window title="BILAN" :index="1">
        <x-sys.label>Volume par semaine</x-sys.label>
        <div class="mt-2 flex h-24 items-end gap-1" role="img" aria-label="Volume soulevé chaque semaine sur 12 semaines">
            @foreach ($weeks as $week)
                <div class="flex-1 rounded-t-sm bg-ice/70 shadow-[0_0_8px_var(--glow-ice)] {{ $loop->last ? '!bg-ice' : '' }}"
                     style="height: {{ max(2, round($week['volume'] / $maxWeekVolume * 100)) }}%" title="{{ \Illuminate\Support\Carbon::parse($week['week'])->translatedFormat('j M') }} · {{ \App\Support\Format::kg($week['volume']) }}"></div>
            @endforeach
        </div>
        <div class="sys-num mt-1 flex justify-between text-xs text-steel">
            <span>{{ \Illuminate\Support\Carbon::parse($weeks->first()['week'])->translatedFormat('j M') }}</span>
            <span>cette semaine · {{ \App\Support\Format::kg($weeks->last()['volume']) }}</span>
        </div>

        <div class="sys-row mt-3 text-sm">
            <span>Séances cette semaine</span>
            <span class="sys-num font-bold text-ice">{{ $weeks->last()['sessions'] }}@if ($sessionGoal) / {{ $sessionGoal }}@endif</span>
        </div>

        <x-sys.label class="mt-3">Meilleures progressions du mois</x-sys.label>
        @forelse ($topProgress as $row)
            <a href="{{ route('progress', $row['exercise']) }}" class="sys-row text-sm">
                <span>{{ $row['exercise']->name }}</span>
                <span class="sys-num font-bold text-ice">+{{ $row['gain_pct'] }} %</span>
            </a>
        @empty
            <p class="mt-1 text-sm text-mist">Continue à t'entraîner : tes progressions du mois apparaîtront ici.</p>
        @endforelse
    </x-sys.window>

    <div class="grid grid-cols-2 gap-3">
        <x-sys.button :href="route('history')" variant="ghost">Historique</x-sys.button>
        <x-sys.button :href="route('records')" variant="ghost">Records</x-sys.button>
    </div>

    <x-sys.window title="MORPHOLOGIE" :index="1">
        <form wire:submit="save" class="space-y-4" novalidate>
            <div>
                <p class="sys-label mb-1">Sexe</p>
                <div class="grid grid-cols-2 gap-2">
                    @foreach (['male' => 'Homme', 'female' => 'Femme'] as $value => $label)
                        <label @class(['sys-chip cursor-pointer py-3 text-center text-sm', 'sys-chip--active' => $sex === $value])>
                            <input type="radio" wire:model.live="sex" value="{{ $value }}" class="sr-only">{{ $label }}
                        </label>
                    @endforeach
                </div>
                @error('sex') <p class="sys-error">{{ $message }}</p> @enderror
            </div>
            <div class="grid grid-cols-2 gap-3">
                <x-sys.field name="heightCm" label="Taille (cm)" inputmode="numeric" wire:model="heightCm" />
                <x-sys.field name="weightKg" label="Poids (kg)" inputmode="decimal" wire:model="weightKg" />
            </div>
            @if ($user->bmi())
                <p class="sys-num text-sm text-mist">IMC indicatif : {{ number_format($user->bmi(), 1, ',', ' ') }}</p>
            @endif
            <x-sys.button type="submit">Enregistrer</x-sys.button>
            @if ($saved) <p class="text-center text-sm text-ice">Profil enregistré ✓</p> @endif
        </form>
    </x-sys.window>

    <x-sys.window title="PROFIL DE FORCE" :index="3">
        @forelse ($maxes as $max)
            <div class="sys-row text-sm">
                <span>{{ $max->exercise->name }}</span>
                <span class="sys-num"><span class="font-bold text-ice">{{ $max->label() }}</span> <span class="text-mist">· {{ $max->measured_at->translatedFormat('j M') }}</span></span>
            </div>
        @empty
            <p class="text-sm text-mist">Pas encore calibré : TON EGO ne connaît pas ta puissance.</p>
        @endforelse
        <a href="{{ route('calibration') }}" class="sys-label mt-3 block text-right">{{ $maxes->isEmpty() ? 'Lancer le calibrage' : 'Recalibrer' }}</a>
    </x-sys.window>

    <x-sys.window title="MODE PAUSE" :index="3">
        @if ($user->isPaused())
            <p class="text-sm text-mist">
                QUÊTES SUSPENDUES depuis le {{ $user->paused_at->translatedFormat('j F') }}
                {{ $user->paused_until ? 'jusqu\'au '.$user->paused_until->translatedFormat('j F').' inclus' : 'jusqu\'à ton retour' }}.
                Ta série ({{ $user->streak_days }} j) est gelée.
            </p>
            <x-sys.button class="mt-3" wire:click="resume">Reprendre les quêtes</x-sys.button>
        @else
            <p class="mb-3 text-sm text-mist">Blessure, vacances ? Suspends tes quêtes : aucun jour raté, ta série est gelée.</p>
            <x-sys.field name="pauseUntil" label="Jusqu'au (facultatif)" type="date" wire:model="pauseUntil" />
            <x-sys.button variant="ghost" class="mt-3" wire:click="pause">Suspendre les quêtes</x-sys.button>
        @endif
    </x-sys.window>

    @if ($program)
        <x-sys.window title="ENCHAÎNEMENT" :index="1">
            <p class="mb-3 text-sm text-mist">Comment ton programme passe d'une séance à l'autre.</p>
            <div class="grid grid-cols-2 gap-2">
                <button type="button" wire:click="setSequencing('calendar')" @class(['sys-chip px-2 py-3 text-center', 'sys-chip--active' => ! $program->isSequential()])>
                    <span class="block text-sm font-bold text-ice">Calendaire</span>
                    <span class="sys-label block whitespace-normal !tracking-normal leading-tight">par date</span>
                </button>
                <button type="button" wire:click="setSequencing('sequential')" @class(['sys-chip px-2 py-3 text-center', 'sys-chip--active' => $program->isSequential()])>
                    <span class="block text-sm font-bold text-ice">Séquentiel</span>
                    <span class="sys-label block whitespace-normal !tracking-normal leading-tight">dans l'ordre</span>
                </button>
            </div>
            <p class="sys-num mt-3 text-xs text-steel">
                @if ($program->isSequential())
                    La séance reste affichée tant que tu ne l'as pas faite. Un jour sans séance ne casse rien : tu avances en accomplissant, chaque muscle à son tour.
                @else
                    La séance du jour suit le calendrier. Non faite dans la journée, elle échoue et la série retombe à 0.
                @endif
            </p>
        </x-sys.window>
    @endif

    <x-sys.window title="TITRES" :index="2">
        @foreach (\App\Game\Titles::CATALOG as $key => $title)
            @if (in_array($key, $unlocked, true))
                <button type="button" wire:click="equipTitle('{{ $key }}')" class="sys-row w-full text-left">
                    <span class="font-semibold">{{ $title['name'] }}</span>
                    <span @class(['sys-label', '!text-ice' => $user->equipped_title === $key])>{{ $user->equipped_title === $key ? 'Équipé' : 'Équiper' }}</span>
                </button>
            @else
                <div class="sys-row opacity-60">
                    <span>🔒 {{ $title['name'] }}</span>
                    <span class="text-right text-xs text-mist">{{ $title['condition'] }}</span>
                </div>
            @endif
        @endforeach
    </x-sys.window>

    <x-sys.window title="MES DONNÉES" :index="2">
        <p class="text-sm text-mist">Toutes tes séries (date, exercice, charge, répétitions, ressenti) dans un fichier tableur, à garder où tu veux.</p>
        <a href="{{ route('profile.export') }}" class="sys-btn sys-btn--ghost mt-3" download>Télécharger mes séries (.csv)</a>
        <a href="{{ route('profile.upcoming') }}" class="sys-btn sys-btn--ghost mt-2" download>Mes 7 prochaines séances, pour une IA (.md)</a>
    </x-sys.window>

    <x-sys.window title="ZONE DANGEREUSE" variant="alert" :index="3">
        @if ($confirmingReset)
            <p class="text-sm">Tout sera effacé : séances, records, profil de force, XP, niveau, titres, série, quêtes, charges et programme. Ton compte, ta morphologie et tes groupes sont gardés. <span class="font-bold text-alert">C'est définitif.</span></p>
            <x-sys.field name="resetConfirm" label="Tape EFFACER pour confirmer" wire:model="resetConfirm" autocomplete="off" autocapitalize="characters" />
            <div class="mt-3 grid grid-cols-2 gap-2">
                <x-sys.button variant="ghost" wire:click="$set('confirmingReset', false)">Annuler</x-sys.button>
                <x-sys.button class="!bg-alert !text-void" wire:click="resetEverything" wire:loading.attr="disabled">Tout effacer</x-sys.button>
            </div>
        @else
            <p class="text-sm text-mist">Repartir de zéro : efface toute ta progression.</p>
            <x-sys.button variant="ghost" class="mt-3 !text-alert" wire:click="askReset">Réinitialiser mes stats</x-sys.button>
        @endif
    </x-sys.window>

    <form method="POST" action="{{ route('logout') }}">
        @csrf
        <x-sys.button type="submit" variant="ghost">Se déconnecter</x-sys.button>
    </form>
</div>
