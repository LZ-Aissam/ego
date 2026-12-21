<div class="space-y-4">
    <a href="{{ route('records') }}" class="sys-label">Records</a>
    <h1 class="text-2xl font-bold">Bilan force</h1>
    @if ($cycle)
        <p class="sys-num text-xs uppercase tracking-wider text-ice">{{ $cycle }}</p>
    @endif

    @forelse ($lifts as $i => $lift)
        <x-sys.window :title="mb_strtoupper($lift['exercise']->name)" :index="$i">
            @php($tone = ['progress' => 'text-ice', 'technical' => 'text-ice', 'stagnation' => 'text-amber', 'regression' => 'text-alert', 'fatigue' => 'text-amber', 'low_frequency' => 'text-amber'][$lift['state']] ?? 'text-steel')
            <p class="sys-num text-sm font-bold uppercase tracking-wider {{ $tone }}">{{ $lift['label'] }}</p>
            <p class="mt-1 text-sm text-mist">{{ $lift['explanation'] }}</p>

            <dl class="sys-num mt-3 grid grid-cols-2 gap-x-4 gap-y-1 text-xs">
                <dt class="text-steel">Dernière perf. lourde</dt><dd class="text-right">{{ $lift['lastPerformance'] ?? '—' }}</dd>
                <dt class="text-steel">1RM estimé</dt><dd class="text-right">{{ $lift['e1rm'] ? \App\Support\Format::kg($lift['e1rm']) : '—' }}</dd>
                <dt class="text-steel">Record réel</dt><dd class="text-right">{{ $lift['record'] ?? '—' }}</dd>
                <dt class="text-steel">Training Max</dt><dd class="text-right">{{ $lift['tm'] ? \App\Support\Format::kg($lift['tm']) : '—' }}</dd>
                <dt class="text-steel">Force relative</dt><dd class="text-right">{{ $lift['relative'] !== null ? number_format($lift['relative'], 2, ',', ' ').' × PDC' : '—' }}</dd>
                <dt class="text-steel">Dernier lourd</dt><dd class="text-right">{{ $lift['daysSinceHeavy'] === null ? '—' : 'il y a '.$lift['daysSinceHeavy'].' j' }}</dd>
            </dl>

            @if ($lift['points'])
                <svg viewBox="0 0 320 60" class="mt-3 h-14 w-full overflow-visible" role="img" aria-label="1RM estimé par séance lourde">
                    <polyline points="{{ $lift['points'] }}" fill="none" stroke="#5ad8ff" stroke-width="2" stroke-linejoin="round" stroke-linecap="round"/>
                </svg>
                <p class="sys-num text-xs text-steel">1RM estimé · {{ $lift['sessions'] }} séances lourdes en 8 semaines</p>
            @endif

            <div class="mt-3 border-l-2 border-ice bg-ice/10 px-3 py-2 text-sm">
                <p class="sys-num text-xs uppercase tracking-wider text-ice">Prochaine charge · {{ $lift['next']['kg'] }} · décision : {{ $lift['decision'] }}</p>
                <p class="mt-1 text-xs text-mist">{{ $lift['next']['rule'] }}</p>
                <p class="mt-1">{{ $lift['action'] }}</p>
            </div>
        </x-sys.window>
    @empty
        <x-sys.window><p class="text-mist">Pas de mouvement principal dans ton programme actif.</p></x-sys.window>
    @endforelse

    <x-sys.window title="ENTRAÎNEMENT">
        <dl class="sys-num grid grid-cols-2 gap-x-4 gap-y-1 text-sm">
            @foreach ($sessions as $days => $count)
                <dt class="text-steel">Séances sur {{ $days }} jours</dt><dd class="text-right">{{ $count }}</dd>
            @endforeach
            <dt class="text-steel">Durée réelle d'une rotation</dt><dd class="text-right">{{ $rotationDays === null ? '—' : $rotationDays.' jours' }}</dd>
        </dl>
        <p class="sys-label mt-3 mb-1">Séries prévues par rotation</p>
        <dl class="sys-num grid grid-cols-2 gap-x-4 gap-y-1 text-xs">
            @foreach ($planned as $label => $count)
                <dt class="text-steel">{{ $label }}</dt><dd class="text-right">{{ $count }}</dd>
            @endforeach
        </dl>
        <p class="sys-label mt-3 mb-1">Séries faites sur 30 jours</p>
        @if ($muscles)
            <dl class="sys-num grid grid-cols-2 gap-x-4 gap-y-1 text-xs">
                @foreach ($muscles as $muscle => $count)
                    <dt class="text-steel">{{ ucfirst($muscle) }}</dt><dd class="text-right">{{ $count }}</dd>
                @endforeach
            </dl>
        @else
            <p class="text-xs text-mist">Aucune série ces 30 derniers jours.</p>
        @endif
    </x-sys.window>

    <x-sys.window title="ÉTAT PHYSIQUE">
        @if ($weights['count'] === 0)
            <p class="text-sm text-mist">Aucune pesée : pèse-toi dans Records pour suivre ta force relative.</p>
        @else
            <p class="sys-num text-sm">Poids : {{ \App\Support\Format::kg((float) $weights['last']) }}
                @if ($weights['average'] !== null) · moyenne des 3 dernières pesées : {{ \App\Support\Format::kg($weights['average']) }} @endif
            </p>
            @if ($weights['average'] === null)
                <p class="text-xs text-mist">{{ $weights['count'] }} pesée(s) : il en faut au moins 3 pour une moyenne glissante.</p>
            @endif
            @if ($weights['points'])
                <svg viewBox="0 0 320 60" class="mt-2 h-14 w-full overflow-visible" role="img" aria-label="Évolution du poids">
                    <polyline points="{{ $weights['points'] }}" fill="none" stroke="#5ad8ff" stroke-width="2" stroke-linejoin="round"/>
                </svg>
            @endif
        @endif

        <p class="sys-label mt-3 mb-1">Nutrition (7 derniers jours)</p>
        @if ($nutrition['average'] === null)
            <p class="text-xs text-mist">Rien de noté : remplis la carte « Nutrition du jour » de l'accueil.</p>
        @else
            <p class="sys-num text-sm">Protéines : {{ $nutrition['average'] }} g en moyenne{{ $nutrition['target'] ? ' / objectif '.$nutrition['target'].' g' : '' }} · {{ $nutrition['logged'] }} jour(s) notés sur 7</p>
        @endif
        @foreach ($nutrition['supplements'] as $name => $days)
            <p class="sys-num text-xs">{{ $name }} : {{ $days }} / 7 jours</p>
        @endforeach

        <p class="sys-label mt-3 mb-1">Douleurs (14 derniers jours)</p>
        @forelse ($pains as $pain)
            <p class="text-sm">{{ \App\Models\ExerciseNote::PAIN_ZONES[$pain->pain_zone] ?? $pain->pain_zone }}{{ $pain->pain_level !== null ? ' '.$pain->pain_level.'/10' : '' }} · {{ $pain->exercise->name }} · {{ $pain->created_at->translatedFormat('j M') }}</p>
        @empty
            <p class="text-xs text-mist">Aucune douleur signalée.</p>
        @endforelse

        <p class="sys-label mt-3 mb-1">Forme du jour (30 jours)</p>
        @if ($readiness)
            <p class="sys-num text-xs">Au top {{ $readiness['high'] ?? 0 }} · normale {{ $readiness['normal'] ?? 0 }} · fatigué {{ $readiness['low'] ?? 0 }}</p>
        @else
            <p class="text-xs text-mist">Pas encore renseignée.</p>
        @endif
        <p class="mt-3 text-xs text-steel">Sommeil et chaleur : pas encore suivis dans l'appli, donc rien n'est affiché à leur sujet.</p>
    </x-sys.window>
</div>
