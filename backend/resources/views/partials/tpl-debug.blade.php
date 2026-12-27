@php
    // 模板调试面板：默认关闭。
    // 开启方式：后台设置里写一个 tpl_debug_key（任意随机串），访问页面时带 ?tpl-debug=<这个串>。
    // 没配 key 时永远不出——避免把内部路径暴露给陌生人。
    $tplDebugKey = (string) setting('tpl_debug_key');
    $tplDebugOn = $tplDebugKey !== ''
        && hash_equals($tplDebugKey, (string) request()->query('tpl-debug'));

    $tplTrail = $tplDebugOn ? app(\App\Core\Theme\TemplateResolver::class)->trail() : [];
@endphp
@if($tplDebugOn)
    <div class="tpl-debug">
        <style>
            .tpl-debug {
                max-width: 1080px; margin: 0 auto 18px; padding: 14px 18px;
                background: #0f1720; color: #c8d3de; border-radius: 10px;
                font: 12px/1.7 ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
                overflow-x: auto;
            }
            .tpl-debug h4 { margin: 0 0 8px; font-size: 12px; color: #7dd3fc; letter-spacing: .06em; }
            .tpl-debug .hit { color: #86efac; }
            .tpl-debug .miss { color: #6b7c8c; }
            .tpl-debug .owner-theme { color: #fcd34d; }
            .tpl-debug .owner-core { color: #93c5fd; }
            .tpl-debug ol { margin: 6px 0 0; padding-left: 18px; }
            .tpl-debug li { margin: 1px 0; }
            .tpl-debug .path { color: #94a3b8; word-break: break-all; }
        </style>
        <h4>模板调试</h4>
        @if(empty($tplTrail))
            <div class="miss">本页没有走模板层级解析（可能直接渲染固定视图）。</div>
        @else
            <div>
                命中：<span class="hit">{{ $tplTrail['hit'] ?? '（未命中）' }}</span>
                @if(!empty($tplTrail['owner']))
                    · 归属：<span class="owner-{{ $tplTrail['owner'] }}">{{ $tplTrail['owner'] === 'theme' ? '主题' : '内核' }}</span>
                @endif
            </div>
            @if(!empty($tplTrail['path']))
                <div class="path">{{ $tplTrail['path'] }}</div>
            @endif
            <ol>
                @foreach($tplTrail['candidates'] as $c)
                    <li class="{{ $c['exists'] ? 'hit' : 'miss' }}">
                        {{ $c['name'] }}
                        @if($c['exists'])
                            · {{ $c['owner'] === 'theme' ? '主题' : '内核' }} 命中
                        @else
                            · 不存在
                        @endif
                    </li>
                @endforeach
            </ol>
        @endif
    </div>
@endif
