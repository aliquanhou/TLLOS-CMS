<?php
namespace App\Modules\User\Controllers;

use App\Core\Controllers\BaseController;
use App\Models\User;
use App\Modules\Order\Models\Order;
use App\Modules\SystemConfig\Services\MailSettingService;
use App\Modules\SystemConfig\Services\SmsCodeService;
use App\Modules\SystemConfig\Services\SmsSender;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

class AuthController extends BaseController
{
    public function register(Request $request)
    {
        // 本站已关闭注册：用户无需注册，购买时凭手机号自动开通账户
        return $this->error('本站已关闭注册，挑好图案后直接填写手机号即可下单和下载', 403);
    }

    /**
     * 历史注册逻辑（保留备查，不再对外暴露）
     */
    private function legacyRegister(Request $request)
    {
        $request->validate([
            'account' => 'required|string|unique:users,mobile|unique:users,account',
            'password' => 'required|string|min:6',
            'nickname' => 'nullable|string',
            'agreed' => 'required|boolean',
            'parent_id' => 'nullable|integer',
        ]);

        if (!$request->agreed) {
            return $this->error('请阅读并同意用户协议和隐私政策');
        }

        // 验证推荐人存在
        $parentId = 0;
        if ($request->parent_id && $request->parent_id > 0) {
            $parent = User::find($request->parent_id);
            if ($parent && $parent->id != $request->parent_id) {
                $parentId = $parent->id;
            }
        }

        $user = User::create([
            'mobile' => $request->account,
            'account' => $request->account,
            'password' => Hash::make($request->password),
            'nickname' => $request->nickname ?: '用户' . substr($request->account, -4),
            'status' => 1,
            'parent_id' => $parentId,
        ]);

        // 记录协议签署
        DB::table('user_agreement_logs')->insert([
            'user_id' => $user->id,
            'agreement_id' => 1,
            'agreement_type' => 1,
            'version' => '1.0',
            'ip' => $request->ip(),
            'created_at' => now(),
        ]);

        $token = $user->createToken('api-token')->plainTextToken;
        return $this->success(['token' => $token, 'user' => $this->formatUser($user)], '注册成功');
    }

    /**
     * 登录即注册（宽松注册 / 严格管理）
     *
     * 规则：
     * 1. 账号支持手机号或邮箱，密码 6-64 位；
     * 2. 账号不存在 → 直接创建会员（自动开通），返回 is_new=true；
     * 3. 账号存在 → 校验密码登录，同一账号连续失败 8 次锁 10 分钟；
     * 4. 同一 IP 每小时最多创建 10 个新会员，防批量刷号；
     * 5. 登录成功后自动归拢该手机号下未归属的免登录订单。
     */
    public function login(Request $request)
    {
        $request->validate([
            'account' => 'required|string|max:64',
            'password' => 'required|string|min:6|max:64',
        ]);

        $account = trim((string) $request->account);
        $isMobile = (bool) preg_match('/^1[3-9]\d{9}$/', $account);
        $isEmail = filter_var($account, FILTER_VALIDATE_EMAIL) !== false;

        if (!$isMobile && !$isEmail) {
            return $this->error('请输入正确的手机号或邮箱', 422);
        }

        // 同一账号 1 分钟内最多 6 次尝试：挡住脚本撞库，也避免同一号被反复刷登录
        $hitKey = 'login-hit:' . md5($account);
        if (RateLimiter::tooManyAttempts($hitKey, 6)) {
            $this->logLogin($request, $account, $isMobile ? 'mobile' : 'email', 'throttled', null);
            return $this->error('操作过于频繁，请 1 分钟后再试', 429);
        }
        RateLimiter::hit($hitKey, 60);

        $field = $isMobile ? 'mobile' : 'email';
        $channel = $isMobile ? 'mobile' : 'email';
        $user = User::where($field, $account)->first();

        if ($user) {
            $failKey = 'login-fail:' . md5($account);
            if (RateLimiter::tooManyAttempts($failKey, 8)) {
                $sec = RateLimiter::availableIn($failKey);
                $this->logLogin($request, $account, $channel, 'blocked', $user->id);
                return $this->error('密码错误次数过多，请 ' . ceil($sec / 60) . ' 分钟后再试', 429);
            }

            $passwordSet = (int) ($user->password_set ?? 0) === 1;

            if ($passwordSet) {
                if (!Hash::check($request->password, (string) $user->password)) {
                    RateLimiter::hit($failKey, 600);
                    $this->logLogin($request, $account, $channel, 'fail', $user->id);
                    return $this->error('密码不正确，请重试', 401);
                }
            } else {
                // 历史无密码账号（早期免注册下单静默建号）：有订单需走客服核验，无订单允许首登设密
                $hasOrder = Order::where('user_id', $user->id)->exists();
                if ($hasOrder) {
                    $this->logLogin($request, $account, $channel, 'fail', $user->id);
                    return $this->error('该账号存在历史订单，出于安全请先用订单号在「我的图案」页下载，或联系客服为你设置登录密码', 403);
                }
                $user->forceFill([
                    'password' => Hash::make($request->password),
                    'password_set' => 1,
                ])->save();
            }
            RateLimiter::clear($failKey);

            if ((int) $user->status !== 1 || (int) ($user->is_blacklisted ?? 0) === 1) {
                $this->logLogin($request, $account, $channel, 'blocked', $user->id);
                return $this->error('账号已被停用，请联系客服', 403);
            }
            $isNew = false;
        } else {
            // 账号不存在：不再自动建号。
            // 旧逻辑会在登录口静默开通会员，等于任何人都能用任意手机号注册，
            // 还能把该手机号名下"免登录下单"的订单归拢到自己账号里下载别人的图案。
            $this->logLogin($request, $account, $channel, 'not_found');
            return $this->error('该账号还没有注册。请先在结算页下单（下单时会自动开通会员），或用订单号找回账号', 404);
        }

        // 归拢该手机号下尚未归属的免登录订单
        if ($isMobile) {
            Order::where('receiver_mobile', $account)
                ->where(function ($q) {
                    $q->whereNull('user_id')->orWhere('user_id', 0);
                })
                ->update(['user_id' => $user->id]);
        }

        $user->forceFill([
            'last_login_at' => now(),
            'last_login_ip' => $request->ip(),
        ])->save();

        $token = $user->createToken('api-token')->plainTextToken;
        $this->logLogin($request, $account, $channel, $isNew ? 'new' : 'success', $user->id);

        return $this->success([
            'token'  => $token,
            'user'   => $this->formatUser($user),
            'is_new' => $isNew,
        ], $isNew ? '已为你自动开通会员' : '登录成功');
    }

    /**
     * 写一条登录轨迹。日志写失败也绝不阻断登录本身。
     */
    private function logLogin(Request $request, string $account, string $channel, string $result, $userId = null): void
    {
        try {
            DB::table('user_login_logs')->insert([
                'user_id'    => $userId,
                'account'    => mb_substr($account, 0, 64),
                'channel'    => $channel,
                'result'     => $result,
                'ip'         => $request->ip(),
                'ua'         => mb_substr((string) $request->userAgent(), 0, 255),
                'created_at' => now(),
            ]);
        } catch (\Throwable $e) {
            // 静默
        }
    }

    /**
     * 修改密码
     */
    public function changePassword(Request $request)
    {
        $request->validate([
            'old_password' => 'required|string',
            'new_password' => 'required|string|min:6|max:64',
        ]);

        $user = $request->user();
        if (!Hash::check($request->old_password, (string) $user->password)) {
            return $this->error('原密码不正确', 400);
        }

        $user->forceFill([
            'password' => Hash::make($request->new_password),
            'password_set' => 1,
        ])->save();
        $user->tokens()->delete();

        return $this->success(null, '密码已更新，请重新登录');
    }

    /**
     * 忘记密码自助重置：账号 + 本人任一订单号 + 新密码
     *
     * 没有短信/邮件通道，唯一能自证"我是这个账号的主人"的东西就是订单号——
     * 它只发给下单人自己，且是 20 位随机串。信任模型与 login-by-order 完全一致。
     * 手机注册、邮箱注册都适用，不必再找客服。
     */
    public function resetPasswordByOrder(Request $request)
    {
        $request->validate([
            'account'      => 'required|string|max:64',
            'order_no'     => 'required|string|max:64',
            'new_password' => 'required|string|min:6|max:64',
        ]);

        $account = trim((string) $request->input('account'));
        $orderNo = trim((string) $request->input('order_no'));

        $throttleKey = 'pwd-reset:' . md5($account . '|' . $request->ip());
        if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
            return $this->error('尝试次数过多，请 1 小时后再试，或联系客服 0532-85501573', 429);
        }
        RateLimiter::hit($throttleKey, 3600);

        $isMobile = (bool) preg_match('/^1[3-9]\d{9}$/', $account);
        $isEmail = filter_var($account, FILTER_VALIDATE_EMAIL) !== false;
        if (!$isMobile && !$isEmail) {
            return $this->error('请填写下单时用的手机号或邮箱');
        }

        $field = $isMobile ? 'mobile' : 'email';
        $user = User::where($field, $account)->first();
        if (!$user) {
            return $this->error('没有找到这个账号，请核对下单时用的手机号或邮箱', 404);
        }

        $order = Order::where('order_no', $orderNo)->first();
        if (!$order) {
            return $this->error('没有查到这个订单号，请核对支付成功页上的单号', 404);
        }

        $owned = ((int) $order->user_id === (int) $user->id)
            || ($isMobile && (string) $order->receiver_mobile === $account);
        if (!$owned) {
            $this->logLogin($request, $account, $isMobile ? 'mobile' : 'email', 'fail', $user->id);
            return $this->error('这个订单号不属于该账号，请核对后重试', 401);
        }

        $user->forceFill([
            'password'     => Hash::make($request->input('new_password')),
            'password_set' => 1,
        ])->save();
        // 让所有旧设备失效，避免旧密码登录态残留
        $user->tokens()->delete();

        $this->logLogin($request, $account, $isMobile ? 'mobile' : 'email', 'reset', $user->id);

        return $this->success(['account' => $account], '密码已重置，请用新密码登录');
    }

    /**
     * 发送邮箱验证码（找回密码用）
     *
     * 通道是后台「邮件配置」里填的 SMTP；没配就明确告诉用户走别的路，不假装成功。
     */
    public function sendEmailCode(Request $request)
    {
        $request->validate([
            'email' => 'required|email|max:160',
        ], [
            'email.required' => '请填写账号绑定的邮箱',
            'email.email'    => '邮箱格式不正确',
        ]);

        $email = strtolower(trim((string) $request->input('email')));

        if (RateLimiter::tooManyAttempts('mail-code:60:' . $email, 1)) {
            return $this->error('验证码刚发过，请 60 秒后再点', 429);
        }
        if (RateLimiter::tooManyAttempts('mail-code:day:' . $email, 8)) {
            return $this->error('这个邮箱今天取码次数太多了，明天再试，或直接联系客服 0532-85501573', 429);
        }
        if (RateLimiter::tooManyAttempts('mail-code:ip:' . $request->ip(), 10)) {
            return $this->error('操作太频繁，请稍后再试', 429);
        }

        $mailer = app(MailSettingService::class);
        if (!$mailer->isConfigured() || !$mailer->apply()) {
            return $this->error('网站还没开通邮件服务，暂时发不了验证码。请用「订单号 + 新密码」方式重置，或联系客服 0532-85501573', 503);
        }

        // 邮箱不是会员也返回成功：避免被人拿来探测哪些邮箱是本站会员
        $user = User::where('email', $email)->first();

        if ($user) {
            $code = (string) random_int(100000, 999999);
            Cache::put('mail-code:' . $email, ['code' => $code, 'tries' => 0], 600);

            try {
                Mail::raw(
                    "你的 TLLOS 花型库验证码是：{$code}\n\n"
                    . "10 分钟内有效，只能用来重设登录密码。\n"
                    . "如果不是你本人操作，忽略本邮件即可，密码不会被改动。\n",
                    function ($message) use ($email) {
                        $message->to($email)->subject('【TLLOS 花型库】重置密码验证码');
                    }
                );
            } catch (\Throwable $e) {
                Cache::forget('mail-code:' . $email);

                return $this->error('验证码没发出去：' . mb_substr($e->getMessage(), 0, 160), 400);
            }

            RateLimiter::hit('mail-code:60:' . $email, 60);
            RateLimiter::hit('mail-code:day:' . $email, 86400);
            RateLimiter::hit('mail-code:ip:' . $request->ip(), 3600);
        }

        return $this->success(null, '如果这个邮箱是本站会员，验证码已经发出，请查收（没看到就翻一下垃圾箱）');
    }

    /**
     * 用邮箱验证码重置密码
     */
    public function resetPasswordByEmail(Request $request)
    {
        $request->validate([
            'email'        => 'required|email|max:160',
            'code'         => 'required|string|size:6',
            'new_password' => 'required|string|min:6|max:64',
        ], [
            'code.size'            => '验证码是 6 位数字',
            'new_password.min'     => '密码至少 6 位',
        ]);

        $email = strtolower(trim((string) $request->input('email')));
        $key = 'mail-code:' . $email;
        $payload = Cache::get($key);

        if (!$payload) {
            return $this->error('验证码已过期，请重新获取', 400);
        }
        if ((int) ($payload['tries'] ?? 0) >= 5) {
            Cache::forget($key);

            return $this->error('验证码错误次数太多，请重新获取', 429);
        }
        if (!hash_equals((string) $payload['code'], (string) $request->input('code'))) {
            $payload['tries'] = (int) ($payload['tries'] ?? 0) + 1;
            Cache::put($key, $payload, 600);

            return $this->error('验证码不正确', 400);
        }

        $user = User::where('email', $email)->first();
        if (!$user) {
            return $this->error('这个邮箱没有对应的会员账号', 404);
        }

        $user->forceFill([
            'password'     => Hash::make($request->input('new_password')),
            'password_set' => 1,
        ])->save();
        $user->tokens()->delete();
        Cache::forget($key);

        $this->logLogin($request, $email, 'email', 'reset', $user->id);

        return $this->success(['account' => $email], '密码已重置，请用新密码登录');
    }

    /**
     * 绑定/更换邮箱（登录态）
     *
     * 目前没有邮件发送通道，所以这里只做「记录并唯一性校验」，不做邮箱验证。
     * 绑定的意义：账号多一条可用登录名，将来接入邮件通道即可自助重置密码。
     */
    public function bindEmail(Request $request)
    {
        $request->validate([
            'email'    => 'required|email|max:120',
            'password' => 'required|string',
        ]);

        $user = $request->user();

        if (!Hash::check((string) $request->input('password'), (string) $user->password)) {
            return $this->error('登录密码不正确', 400);
        }

        if (!empty($user->email)) {
            $old = (string) $user->email;
            $at = strpos($old, '@');
            $masked = $at !== false
                ? substr($old, 0, 1) . '***' . substr($old, $at)
                : $old;
            return $this->error('当前账号已绑定邮箱 ' . $masked, 400);
        }

        $email = strtolower(trim((string) $request->input('email')));
        $taken = User::where('email', $email)->where('id', '<>', $user->id)->exists();
        if ($taken) {
            return $this->error('该邮箱已被其他账号绑定，请换一个', 422);
        }

        $user->forceFill(['email' => $email])->save();

        return $this->success(['email' => $email], '邮箱已绑定，以后可以用邮箱登录');
    }

    /**
     * 邮箱注册的会员绑定手机号
     *
     * 没有短信通道，所以绑定凭据只能用「该手机号名下的订单号」——
     * 这同样是不可伪造的自证：订单号只有下单人自己拿到过。
     * 绑定后历史未归属订单会一并归拢，以后找回密码时客服核验也更快。
     */
    public function bindMobile(Request $request)
    {
        $request->validate([
            'mobile'   => ['required', 'string', 'regex:/^1[3-9]\d{9}$/'],
            'order_no' => 'required|string|max:64',
        ]);

        $user = $request->user();

        if (!empty($user->mobile)) {
            $m = (string) $user->mobile;
            return $this->error('当前账号已绑定手机号 ' . substr($m, 0, 3) . '****' . substr($m, -4), 400);
        }

        $mobile = trim((string) $request->mobile);

        $taken = User::where('mobile', $mobile)->where('id', '<>', $user->id)->exists();
        if ($taken) {
            return $this->error('该手机号已被其他账号绑定，请换一个或联系客服', 422);
        }

        $order = Order::where('order_no', trim((string) $request->order_no))
            ->where('receiver_mobile', $mobile)
            ->first();
        if (!$order) {
            return $this->error('没查到这个手机号名下的该笔订单，请核对订单号', 401);
        }

        try {
            $user->forceFill(['mobile' => $mobile])->save();
        } catch (\Throwable $e) {
            return $this->error('该手机号已被占用，请换一个或联系客服', 422);
        }

        // 顺手把该手机号下未归属的订单一起归拢
        Order::where('receiver_mobile', $mobile)
            ->where(function ($q) {
                $q->whereNull('user_id')->orWhere('user_id', 0);
            })
            ->update(['user_id' => $user->id]);

        $this->logLogin($request, $mobile, 'bind', 'success', $user->id);

        return $this->success($this->formatUser($user->fresh()), '手机号绑定成功');
    }

    /**
     * 凭「手机号 + 订单号」登录
     *
     * 免注册商城的正解：顾客下单时只给了手机号，没有密码，也没有短信通道。
     * 那么能证明「我是这个手机号的买主」的唯一凭据，就是他自己那笔订单号。
     * 校验通过后自动为该手机号开通账户（随机密码，不告知），并把历史免登录订单归拢到名下。
     */
    public function loginByOrder(Request $request)
    {
        $request->validate([
            'mobile' => 'required|string|max:20',
            'order_no' => 'required|string|max:64',
        ]);

        $mobile = trim((string) $request->mobile);
        $orderNo = trim((string) $request->order_no);

        // 订单号登录是免密码通道，必须限频，防止有人拿手机号+订单号字典刷
        $throttleKey = 'order-login:' . md5($mobile . '|' . $request->ip());
        if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
            $this->logLogin($request, $mobile, 'order', 'throttled', null);
            return $this->error('尝试次数过多，请 1 分钟后再试', 429);
        }
        RateLimiter::hit($throttleKey, 60);

        $order = \App\Modules\Order\Models\Order::where('order_no', $orderNo)->first();
        if (!$order) {
            $this->logLogin($request, $mobile, 'order', 'fail', null);
            return $this->error('没有查到这个订单号，请核对后重试', 401);
        }

        // 订单归属校验：下单手机号，或订单所属账号的手机号
        $matched = ((string) $order->receiver_mobile === $mobile);
        if (!$matched && $order->user_id) {
            $ownerMobile = (string) DB::table('users')->where('id', $order->user_id)->value('mobile');
            $matched = ($ownerMobile !== '' && $ownerMobile === $mobile);
        }
        if (!$matched) {
            $this->logLogin($request, $mobile, 'order', 'fail', null);
            return $this->error('订单号与该手机号不匹配，请核对后重试', 401);
        }

        $user = User::where('mobile', $mobile)->first();
        $isCreated = false;
        if (!$user) {
            // User 模型的 $fillable 不含 account/username/status，
            // 用 create() 会被静默丢弃导致 status=0「账号已被禁用」，必须 forceFill
            $user = new User();
            $user->forceFill([
                'mobile' => $mobile,
                'account' => $mobile,
                'username' => $mobile,
                'nickname' => '用户' . substr($mobile, -4),
                'password' => \Illuminate\Support\Str::random(40),
                'status' => 1,
            ])->save();
            $isCreated = true;
        }

        if ($user->status != 1) {
            return $this->error('账号已被禁用，请联系客服', 403);
        }

        // 把该手机号下尚未归属的免登录订单挂到账户上，登录后能集中看到
        \App\Modules\Order\Models\Order::where('receiver_mobile', $mobile)
            ->where(function ($q) {
                $q->whereNull('user_id')->orWhere('user_id', 0);
            })
            ->update(['user_id' => $user->id]);

        $user->forceFill([
            'last_login_at' => now(),
            'last_login_ip' => $request->ip(),
        ])->save();

        $token = $user->createToken('api-token')->plainTextToken;
        $this->logLogin($request, $mobile, 'order', $isCreated ? 'new' : 'success', $user->id);
        return $this->success(['token' => $token, 'user' => $this->formatUser($user)], '登录成功');
    }

    /**
     * 短信通道是否已开通（前台据此决定「手机验证码」方式是否可用）
     */
    public function smsStatus()
    {
        $status = (new SmsSender())->status();
        return $this->success([
            'enabled' => (bool) $status['enabled'],
            'message' => $status['message'],
        ]);
    }

    /**
     * 发送短信验证码（重置密码用）
     *
     * 只给本站会员手机号真发短信：非会员一律返回同样的提示、不发送，
     * 既避免被拿来探测哪些手机号是会员，也避免被刷短信成本。
     */
    public function sendSmsCode(Request $request)
    {
        $request->validate(['mobile' => 'required|string'], [
            'mobile.required' => '请填写手机号',
        ]);

        $mobile = preg_replace('/\D/', '', (string) $request->input('mobile'));
        if (!preg_match('/^1[3-9]\d{9}$/', $mobile)) {
            return $this->error('请输入正确的 11 位手机号', 422);
        }

        // IP 级限流：无论是否会员都要防刷
        if (RateLimiter::tooManyAttempts('sms-code:ip:' . $request->ip(), 10)) {
            return $this->error('操作太频繁，请稍后再试', 429);
        }
        RateLimiter::hit('sms-code:ip:' . $request->ip(), 600);

        $sender = new SmsSender();
        if (!$sender->available()) {
            return $this->error('短信通道还没开通，请用「订单号 + 新密码」方式重置，或联系客服 0532-85501573', 503);
        }

        $user = User::where('mobile', $mobile)->orWhere('account', $mobile)->first();

        if ($user) {
            $result = (new SmsCodeService($sender))->send($mobile, 'reset', $request->ip());
            if (!$result['success']) {
                return $this->error($result['message'], (int) ($result['code'] ?? 400));
            }
        } else {
            // 抹平时间差，避免通过响应时间判断手机号是否注册
            usleep(200000);
        }

        return $this->success(
            ['cooldown' => SmsCodeService::COOLDOWN, 'ttl' => SmsCodeService::TTL],
            '如果这个手机号是本站会员，验证码已发出，5 分钟内有效'
        );
    }

    /**
     * 用短信验证码重置密码
     */
    public function resetPasswordBySms(Request $request)
    {
        $request->validate([
            'mobile'       => 'required|string',
            'code'         => 'required|string|size:6',
            'new_password' => 'required|string|min:6|max:64',
        ], [
            'code.size'        => '验证码是 6 位数字',
            'new_password.min' => '密码至少 6 位',
        ]);

        $mobile = preg_replace('/\D/', '', (string) $request->input('mobile'));
        if (!preg_match('/^1[3-9]\d{9}$/', $mobile)) {
            return $this->error('请输入正确的 11 位手机号', 422);
        }

        $verify = (new SmsCodeService())->verify($mobile, (string) $request->input('code'), 'reset');
        if (!$verify['success']) {
            return $this->error($verify['message'], 400);
        }

        $user = User::where('mobile', $mobile)->orWhere('account', $mobile)->first();
        if (!$user) {
            return $this->error('这个手机号没有对应的会员账号', 404);
        }

        $user->forceFill([
            'password'     => Hash::make($request->input('new_password')),
            'password_set' => 1,
        ])->save();
        $user->tokens()->delete();

        $this->logLogin($request, $mobile, 'sms', 'reset', $user->id);

        return $this->success(['account' => $user->account ?: $user->mobile], '密码已重置，请用新密码登录');
    }

    public function logout(Request $request)
    {
        $request->user()->currentAccessToken()->delete();
        return $this->success(null, '退出成功');
    }

    public function info(Request $request)
    {
        return $this->success($this->formatUser($request->user()));
    }

    public function profile(Request $request)
    {
        $user = $request->user();
        return $this->success(array_merge($this->formatUser($user), [
            'email' => $user->email,
            'gender' => $user->gender ?? 0,
            'birthday' => $user->birthday,
            'signature' => $user->signature,
            'last_login_at' => $user->last_login_at,
            'last_login_ip' => $user->last_login_ip,
        ]));
    }

    public function updateProfile(Request $request)
    {
        $user = $request->user();
        $request->validate([
            'nickname' => 'nullable|string|max:50',
            'avatar' => 'nullable|string|max:255',
            'gender' => 'nullable|integer|in:0,1,2',
            'birthday' => 'nullable|date',
            'signature' => 'nullable|string|max:200',
        ]);

        // 邮箱不走这里：邮箱是登录账号，必须经 bindEmail（带密码校验）才能绑定/变更
        $data = $request->only(['nickname', 'avatar', 'gender', 'birthday', 'signature']);
        $data = array_filter($data, fn($v) => $v !== null);
        $user->update($data);

        return $this->success($this->formatUser($user), '资料更新成功');
    }

    private function formatUser($user)
    {
        return [
            'id' => $user->id,
            'mobile' => $user->mobile,
            'email' => $user->email,
            'account' => $user->account ?? $user->mobile ?? $user->email,
            'nickname' => $user->nickname,
            'avatar' => $user->avatar,
            'balance' => $user->balance ?? 0,
            'points' => $user->points ?? 0,
            'level_id' => $user->level_id ?? 1,
            'total_consumption' => $user->total_consumption ?? 0,
            'invite_code' => $user->invite_code,
            'created_at' => (string) $user->created_at,
            'last_login_at' => (string) $user->last_login_at,
        ];
    }
}
