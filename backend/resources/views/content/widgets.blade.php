@php
    // 区域内的全部小工具。数据由 WidgetManager 统一算好，模板只排版。
    // 直接用 @include('content.widgets', ['area' => 'footer2']) 即可；
    // 变量名特意用 wblocks，避免被页面自身的 $blocks（内容块）串味。
    $wblocks = $wblocks ?? app(\App\Core\Widget\WidgetManager::class)->blocks($area);
@endphp

@if(count($wblocks))
    <div class="warea warea--{{ $area }}">
        @foreach($wblocks as $b)
            <section class="witem witem--{{ $b['type'] }}">
                @if($b['title'] !== '')
                    <h3 class="wtitle">{{ $b['title'] }}</h3>
                @endif

                @switch($b['type'])
                    @case('text')
                        <div class="wtext">{!! nl2br(e($b['payload']['body'])) !!}</div>
                        @break

                    @case('html')
                        {{-- 管理员主动写的高级块，按信任处理，不做转义 --}}
                        <div class="whtml">{!! $b['payload']['html'] !!}</div>
                        @break

                    @case('links')
                        <ul class="wlinks">
                            @foreach($b['payload']['links'] as $l)
                                <li>
                                    <a href="{{ $l['url'] }}"
                                       @if($l['external']) target="_blank" rel="noopener nofollow" @endif>{{ $l['name'] }}</a>
                                    @if($l['desc'] !== '')
                                        <span>{{ $l['desc'] }}</span>
                                    @endif
                                </li>
                            @endforeach
                        </ul>
                        @break

                    @case('recent')
                        <ul class="wrecent">
                            @foreach($b['payload']['items'] as $it)
                                <li>
                                    <a href="{{ $it['url'] }}">{{ $it['title'] }}</a>
                                    @if($it['date'] !== '')
                                        <em>{{ $it['date'] }}</em>
                                    @endif
                                </li>
                            @endforeach
                        </ul>
                        @break

                    @case('categories')
                        <ul class="wcats">
                            @foreach($b['payload']['items'] as $it)
                                <li>
                                    <a href="{{ $it['url'] }}">{{ $it['name'] }}</a>
                                    <b>{{ $it['count'] }}</b>
                                </li>
                            @endforeach
                        </ul>
                        @break

                    @case('search')
                        <form class="wsearch" method="get" action="{{ $b['payload']['action'] }}">
                            <input type="search" name="keyword" placeholder="搜索内容…" aria-label="搜索内容">
                            <button type="submit">搜索</button>
                        </form>
                        @break

                    @case('block')
                        {{-- S-02：嵌入的正文与内容页同源渲染，这里只负责放进版式 --}}
                        <div class="wblock">{!! $b['payload']['html'] !!}</div>
                        @break
                @endswitch
            </section>
        @endforeach
    </div>
@endif
