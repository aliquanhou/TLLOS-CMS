{{--
    核心评论零件（主题版式只换布局，评论功能仍复用这一份）

    数据来自 ArticlePageController::single()：
      $post->id / $comments / $commentTotal
    登录态沿用前台 SPA 的 localStorage token（同域共享），未登录只显示引导。
--}}
<section class="sheet comments" id="comments" data-post-id="{{ $post->id }}">
    <h3>评论 <span class="cnt">共 {{ $commentTotal ?? 0 }} 条</span></h3>

    @if(!empty($comments))
        <ul class="clist">
            @foreach($comments as $c)
                <li>
                    <div class="cmeta">
                        <b>{{ $c->nickname ?: '匿名用户' }}</b>
                        <span>{{ date('Y-m-d H:i', strtotime($c->created_at)) }}</span>
                    </div>
                    <div class="ctext">{{ $c->content }}</div>
                    @if(!empty($c->reply))
                        <div class="creply"><b>官方回复：</b>{{ $c->reply }}</div>
                    @endif
                </li>
            @endforeach
        </ul>
    @else
        <p class="cempty">还没有评论，来说两句。</p>
    @endif

    <div id="cneed" class="cneed" hidden>评论需要登录后发表。<a href="/shop/login">去登录</a></div>

    <form class="cform" id="cform" hidden>
        <textarea id="cinput" maxlength="1000" placeholder="说说你的看法…（2–1000 字）"></textarea>
        <div class="cfoot">
            <span class="msg" id="cmsg"></span>
            <button type="submit" class="btn" id="csubmit">发表评论</button>
        </div>
    </form>
</section>

<script>
    (function () {
        var box = document.getElementById('comments');
        if (!box) { return; }
        var postId = parseInt(box.getAttribute('data-post-id'), 10);
        var token = '';
        try { token = localStorage.getItem('tllos_pc_token') || ''; } catch (e) { token = ''; }
        var form = document.getElementById('cform');
        var need = document.getElementById('cneed');
        var input = document.getElementById('cinput');
        var msg = document.getElementById('cmsg');
        var btn = document.getElementById('csubmit');

        if (!token) { need.hidden = false; return; }
        form.hidden = false;

        function say(text, ok) {
            msg.textContent = text;
            msg.className = 'msg' + (ok ? ' ok' : '');
        }

        form.addEventListener('submit', function (e) {
            e.preventDefault();
            var content = (input.value || '').trim();
            if (content.length < 2) { say('至少写 2 个字', false); return; }

            btn.disabled = true;
            say('提交中…', true);

            fetch('/api/v1/comments/post', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'Authorization': 'Bearer ' + token
                },
                body: JSON.stringify({ post_id: postId, content: content })
            }).then(function (r) {
                return r.json().then(
                    function (j) { return { ok: r.ok, status: r.status, j: j }; },
                    function () { return { ok: r.ok, status: r.status, j: {} }; }
                );
            }).then(function (res) {
                if (res.ok) { location.reload(); return; }
                btn.disabled = false;
                say((res.j && (res.j.message || res.j.msg)) || '提交失败，请稍后再试', false);
                if (res.status === 401 || res.status === 403 || (res.j && res.j.code === 401)) {
                    form.hidden = true;
                    need.hidden = false;
                }
            }).catch(function () {
                btn.disabled = false;
                say('网络异常，稍后再试', false);
            });
        });
    })();
</script>
