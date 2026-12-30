@php
    // 字段筛选条（C-03）：任何内容类型只要字段声明了 filterable，就自动出这一块。
    // 每个 chip 都是一条可分享的 URL；点已选中的 chip = 取消这一维。
    $fieldDefs = $fieldDefs ?? [];
    $fieldLabels = $fieldLabels ?? [];
    $fieldBuckets = $fieldBuckets ?? [];
    $activeRaw = $activeRaw ?? [];
    $sortOptions = $sortOptions ?? [];
    $appliedSort = $appliedSort ?? '';

    $urlWith = function (array $patch) {
        $q = request()->query();
        foreach ($patch as $k => $v) {
            if ($v === null || $v === '') {
                unset($q[$k]);
            } else {
                $q[$k] = $v;
            }
        }
        unset($q['page']);

        return request()->url() . ($q === [] ? '' : '?' . http_build_query($q));
    };
@endphp

@if(!empty($fieldDefs) || !empty($sortOptions))
    <div class="facets facets--fields">
        @foreach($fieldDefs as $fk => $fdef)
            @php $items = $fieldBuckets[$fk] ?? []; @endphp
            @if(!empty($items))
                <div class="facet">
                    <span class="facet__label">{{ $fdef['label'] }}</span>
                    @foreach($items as $bk => $cnt)
                        @php
                            $bk = (string) $bk;
                            $on = ($activeRaw[$fk] ?? '') === $bk;
                            $cnt = (int) $cnt;
                        @endphp
                        @if($cnt > 0 || $on)
                            <a class="chip {{ $on ? 'on' : '' }}"
                               href="{{ $urlWith(['f_' . $fk => $on ? null : $bk]) }}">{{ $fieldLabels[$fk][$bk] ?? $bk }}<i>{{ $cnt }}</i></a>
                        @else
                            <span class="chip is-off">{{ $fieldLabels[$fk][$bk] ?? $bk }}<i>0</i></span>
                        @endif
                    @endforeach
                </div>
            @endif
        @endforeach

        @if(!empty($sortOptions))
            <div class="facet">
                <span class="facet__label">排序</span>
                <a class="chip {{ $appliedSort === 'newest' || $appliedSort === '' ? 'on' : '' }}"
                   href="{{ $urlWith(['sort' => null]) }}">最新</a>
                <a class="chip {{ $appliedSort === 'views' ? 'on' : '' }}"
                   href="{{ $urlWith(['sort' => 'views']) }}">最多浏览</a>
                @foreach($sortOptions as $sk => $sdef)
                    @php
                        $desc = '-' . $sk;
                        $onDesc = $appliedSort === $desc || $appliedSort === $sk;
                        $isDesc = $appliedSort !== $sk; // 同一字段点两次切换升降
                    @endphp
                    <a class="chip {{ $onDesc ? 'on' : '' }}"
                       href="{{ $urlWith(['sort' => $onDesc ? ($isDesc ? $sk : $desc) : $desc]) }}">{{ $sdef['label'] }}{{ $onDesc ? ($appliedSort === $sk ? ' ↑' : ' ↓') : '' }}</a>
                @endforeach
            </div>
        @endif

        @if(!empty($activeRaw))
            <div class="facet facet--reset">
                <span class="facet__label">已选 {{ count($activeRaw) }} 项</span>
                <a class="chip chip--clear"
                   href="{{ $urlWith(array_combine(array_map(fn ($k) => 'f_' . $k, array_keys($activeRaw)), array_fill(0, count($activeRaw), null)) + ['sort' => null]) }}">清除筛选</a>
            </div>
        @endif
    </div>
@endif
