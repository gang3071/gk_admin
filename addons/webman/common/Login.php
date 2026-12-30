<?php


namespace addons\webman\common;

use addons\webman\Admin;
use addons\webman\model\AdminDepartment;
use addons\webman\model\GameType;
use addons\webman\model\LotteryTicketRecord;
use addons\webman\model\MachineReport;
use addons\webman\model\StoreAgentShiftHandoverRecord;
use addons\webman\model\TicketRecord;
use addons\webman\model\Player;
use addons\webman\model\PlayerDeliveryRecord;
use addons\webman\model\PlayerGameLog;
use addons\webman\model\PlayerLotteryRecord;
use addons\webman\model\PlayerPresentRecord;
use addons\webman\model\PlayerRechargeRecord;
use addons\webman\model\PlayerWithdrawRecord;
use addons\webman\model\PlayGameRecord;
use addons\webman\service\MachineReportAggregator;
use ExAdmin\ui\component\Component;
use ExAdmin\ui\contract\LoginAbstract;
use ExAdmin\ui\response\Message;
use ExAdmin\ui\response\Response;
use ExAdmin\ui\support\Container;
use ExAdmin\ui\support\Request;
use ExAdmin\ui\support\Token;
use Illuminate\Database\Eloquent\Builder;
use support\Cache;

class Login extends LoginAbstract
{

    /**
     * 登陆页
     * @return Component
     */
    public function index(): Component
    {
        $appName = Request()->header('App-Name');
        $view = 'login.vue'; // 默认主站登录页

        // 根据不同的 App-Name 设置不同的标题
        $titles = [
            'zh-CN' => '登录',
            'zh-TW' => '登入',
            'en' => 'Login',
            'jp' => 'ログイン',
        ];

        // 根据不同的 App-Name 选择不同的登录页面和标题
        if ($appName == 'channel') {
            $view = 'channel.vue'; // 渠道/子站登录页
            $titles = [
                'zh-CN' => '渠道登录',
                'zh-TW' => '渠道登入',
                'en' => 'Channel Login',
                'jp' => 'チャネルログイン',
            ];
        } elseif ($appName == 'agent') {
            $view = 'agent.vue'; // 代理登录页
            $titles = [
                'zh-CN' => '代理登录',
                'zh-TW' => '代理登入',
                'en' => 'Agent Login',
                'jp' => 'エージェントログイン',
            ];
        } elseif ($appName == 'store') {
            $view = 'store.vue'; // 店家登录页
            $titles = [
                'zh-CN' => '店家登录',
                'zh-TW' => '店機登入',
                'en' => 'Store Login',
                'jp' => '店舗ログイン',
            ];
        }

        return admin_view(plugin()->webman->getPath() . '/views/' . $view)->attrs([
            'webLogo' => admin_sysconf('web_logo'),
            'webName' => admin_sysconf('web_name'),
            'webMiitbeian' => admin_sysconf('web_miitbeian'),
            'webCopyright' => admin_sysconf('web_copyright'),
            'deBug' => env('APP_DEBUG'),
            'translations' => [
                'zh-CN' => [
                    'title' => $titles['zh-CN'],
                    'username_placeholder' => '请输入账号',
                    'password_placeholder' => '请输入密码',
                    'verify_placeholder' => '请输入验证码',
                    'login_button' => '登录',
                    'username_required' => '请输入账号',
                    'password_required' => '密码输入长度不能少于5位',
                    'verify_required' => '请输入验证码',
                    'remember_me' => '记住我（15天免登录）',
                ],
                'zh-TW' => [
                    'title' => $titles['zh-TW'],
                    'username_placeholder' => '請輸入帳號',
                    'password_placeholder' => '請輸入密碼',
                    'verify_placeholder' => '請輸入驗證碼',
                    'login_button' => '登入',
                    'username_required' => '請輸入帳號',
                    'password_required' => '密碼輸入長度不能少於5位',
                    'verify_required' => '請輸入驗證碼',
                    'remember_me' => '記住我（15天免登入）',
                ],
                'en' => [
                    'title' => $titles['en'],
                    'username_placeholder' => 'Please enter username',
                    'password_placeholder' => 'Please enter password',
                    'verify_placeholder' => 'Please enter verification code',
                    'login_button' => 'Login',
                    'username_required' => 'Please enter username',
                    'password_required' => 'Password must be at least 5 characters',
                    'verify_required' => 'Please enter verification code',
                    'remember_me' => 'Remember me (15 days)',
                ],
                'jp' => [
                    'title' => $titles['jp'],
                    'username_placeholder' => 'ユーザー名を入力してください',
                    'password_placeholder' => 'パスワードを入力してください',
                    'verify_placeholder' => '認証コードを入力してください',
                    'login_button' => 'ログイン',
                    'username_required' => 'ユーザー名を入力してください',
                    'password_required' => 'パスワードは5文字以上である必要があります',
                    'verify_required' => '認証コードを入力してください',
                    'remember_me' => 'ログイン状態を保存（15日間）',
                ],
            ],
        ]);
    }

    /**
     * 渠道/子站登陆页
     * @return Component
     */
    public function channel(): Component
    {
        return admin_view(plugin()->webman->getPath() . '/views/channel.vue')->attrs([
            'webLogo' => admin_sysconf('web_logo'),
            'webName' => admin_sysconf('web_name'),
            'webMiitbeian' => admin_sysconf('web_miitbeian'),
            'webCopyright' => admin_sysconf('web_copyright'),
            'deBug' => env('APP_DEBUG'),
            'translations' => [
                'zh-CN' => [
                    'title' => '渠道登录',
                    'username_placeholder' => '请输入账号',
                    'password_placeholder' => '请输入密码',
                    'verify_placeholder' => '请输入验证码',
                    'login_button' => '登录',
                    'username_required' => '请输入账号',
                    'password_required' => '密码输入长度不能少于5位',
                    'verify_required' => '请输入验证码',
                    'remember_me' => '记住我（15天免登录）',
                ],
                'zh-TW' => [
                    'title' => '渠道登入',
                    'username_placeholder' => '請輸入帳號',
                    'password_placeholder' => '請輸入密碼',
                    'verify_placeholder' => '請輸入驗證碼',
                    'login_button' => '登入',
                    'username_required' => '請輸入帳號',
                    'password_required' => '密碼輸入長度不能少於5位',
                    'verify_required' => '請輸入驗證碼',
                    'remember_me' => '記住我（15天免登入）',
                ],
                'en' => [
                    'title' => 'Channel Login',
                    'username_placeholder' => 'Please enter username',
                    'password_placeholder' => 'Please enter password',
                    'verify_placeholder' => 'Please enter verification code',
                    'login_button' => 'Login',
                    'username_required' => 'Please enter username',
                    'password_required' => 'Password must be at least 5 characters',
                    'verify_required' => 'Please enter verification code',
                    'remember_me' => 'Remember me (15 days)',
                ],
                'jp' => [
                    'title' => 'チャネルログイン',
                    'username_placeholder' => 'ユーザー名を入力してください',
                    'password_placeholder' => 'パスワードを入力してください',
                    'verify_placeholder' => '認証コードを入力してください',
                    'login_button' => 'ログイン',
                    'username_required' => 'ユーザー名を入力してください',
                    'password_required' => 'パスワードは5文字以上である必要があります',
                    'verify_required' => '認証コードを入力してください',
                    'remember_me' => 'ログイン状態を保存（15日間）',
                ],
            ],
        ]);
    }

    /**
     * 代理登陆页
     * @return Component
     */
    public function agent(): Component
    {
        return admin_view(plugin()->webman->getPath() . '/views/agent.vue')->attrs([
            'webLogo' => admin_sysconf('web_logo'),
            'webName' => admin_sysconf('web_name'),
            'webMiitbeian' => admin_sysconf('web_miitbeian'),
            'webCopyright' => admin_sysconf('web_copyright'),
            'deBug' => env('APP_DEBUG'),
            'translations' => [
                'zh-CN' => [
                    'title' => '代理登录',
                    'username_placeholder' => '请输入账号',
                    'password_placeholder' => '请输入密码',
                    'verify_placeholder' => '请输入验证码',
                    'login_button' => '登录',
                    'username_required' => '请输入账号',
                    'password_required' => '密码输入长度不能少于5位',
                    'verify_required' => '请输入验证码',
                    'remember_me' => '记住我（15天免登录）',
                ],
                'zh-TW' => [
                    'title' => '代理登入',
                    'username_placeholder' => '請輸入帳號',
                    'password_placeholder' => '請輸入密碼',
                    'verify_placeholder' => '請輸入驗證碼',
                    'login_button' => '登入',
                    'username_required' => '請輸入帳號',
                    'password_required' => '密碼輸入長度不能少於5位',
                    'verify_required' => '請輸入驗證碼',
                    'remember_me' => '記住我（15天免登入）',
                ],
                'en' => [
                    'title' => 'Agent Login',
                    'username_placeholder' => 'Please enter username',
                    'password_placeholder' => 'Please enter password',
                    'verify_placeholder' => 'Please enter verification code',
                    'login_button' => 'Login',
                    'username_required' => 'Please enter username',
                    'password_required' => 'Password must be at least 5 characters',
                    'verify_required' => 'Please enter verification code',
                    'remember_me' => 'Remember me (15 days)',
                ],
                'jp' => [
                    'title' => 'エージェントログイン',
                    'username_placeholder' => 'ユーザー名を入力してください',
                    'password_placeholder' => 'パスワードを入力してください',
                    'verify_placeholder' => '認証コードを入力してください',
                    'login_button' => 'ログイン',
                    'username_required' => 'ユーザー名を入力してください',
                    'password_required' => 'パスワードは5文字以上である必要があります',
                    'verify_required' => '認証コードを入力してください',
                    'remember_me' => 'ログイン状態を保存（15日間）',
                ],
            ],
        ]);
    }

    /**
     * 店家登陆页
     * @return Component
     */
    public function store(): Component
    {
        return admin_view(plugin()->webman->getPath() . '/views/store.vue')->attrs([
            'webLogo' => admin_sysconf('web_logo'),
            'webName' => admin_sysconf('web_name'),
            'webMiitbeian' => admin_sysconf('web_miitbeian'),
            'webCopyright' => admin_sysconf('web_copyright'),
            'deBug' => env('APP_DEBUG'),
            'translations' => [
                'zh-CN' => [
                    'title' => '店家登录',
                    'username_placeholder' => '请输入账号',
                    'password_placeholder' => '请输入密码',
                    'verify_placeholder' => '请输入验证码',
                    'login_button' => '登录',
                    'username_required' => '请输入账号',
                    'password_required' => '密码输入长度不能少于5位',
                    'verify_required' => '请输入验证码',
                    'remember_me' => '记住我（15天免登录）',
                ],
                'zh-TW' => [
                    'title' => '店機登入',
                    'username_placeholder' => '請輸入帳號',
                    'password_placeholder' => '請輸入密碼',
                    'verify_placeholder' => '請輸入驗證碼',
                    'login_button' => '登入',
                    'username_required' => '請輸入帳號',
                    'password_required' => '密碼輸入長度不能少於5位',
                    'verify_required' => '請輸入驗證碼',
                    'remember_me' => '記住我（15天免登入）',
                ],
                'en' => [
                    'title' => 'Store Login',
                    'username_placeholder' => 'Please enter username',
                    'password_placeholder' => 'Please enter password',
                    'verify_placeholder' => 'Please enter verification code',
                    'login_button' => 'Login',
                    'username_required' => 'Please enter username',
                    'password_required' => 'Password must be at least 5 characters',
                    'verify_required' => 'Please enter verification code',
                    'remember_me' => 'Remember me (15 days)',
                ],
                'jp' => [
                    'title' => '店舗ログイン',
                    'username_placeholder' => 'ユーザー名を入力してください',
                    'password_placeholder' => 'パスワードを入力してください',
                    'verify_placeholder' => '認証コードを入力してください',
                    'login_button' => 'ログイン',
                    'username_required' => 'ユーザー名を入力してください',
                    'password_required' => 'パスワードは5文字以上である必要があります',
                    'verify_required' => '認証コードを入力してください',
                    'remember_me' => 'ログイン状態を保存（15日間）',
                ],
            ],
        ]);
    }

    /**
     * 登录验证
     * @param array $data 提交数据
     * @return Message
     */
    public function check(array $data): Message
    {
        $validator = validator($data, [
            'username' => 'required',
            'source' => 'required',
            'password' => 'required|min:5'
        ], [
            'username.required' => admin_trans('login.account_not_empty'),
            'password.required' => admin_trans('login.password_not_empty'),
            'source.required' => admin_trans('login.source_not_empty'),
            'password.min' => admin_trans('login.password_min_length'),
        ]);
        if ($validator->fails()) {
            return message_error($validator->errors()->first());
        }
        $cacheKey = request()->getRealIp() . date('Y-m-d');
        $errorNum = Cache::get($cacheKey);
        if ($errorNum > 3 && !Container::getInstance()->captcha->check($data['verify'], $data['hash'])) {
            return message_error(admin_trans('login.captcha_error'));
        }
        $model = plugin()->webman->config('database.user_model');
        $type = AdminDepartment::TYPE_DEPARTMENT;
        if ($data['source'] == 'channel') {
            $type = AdminDepartment::TYPE_CHANNEL;
        } elseif ($data['source'] == 'agent') {
            $type = AdminDepartment::TYPE_AGENT;
        } elseif ($data['source'] == 'store') {
            $type = AdminDepartment::TYPE_STORE;
        }
        $user = $model::where('username', $data['username'])->where('type', $type)->first();
        if (!$user || !password_verify($data['password'], $user->password)) {
            Cache::set($cacheKey, $errorNum + 1);
            return message_error(admin_trans('login.error'));
        }

        // 保存用户选择的语言到session
        $locale = null;
        if (!empty($data['locale'])) {
            $validLocales = ['zh-CN', 'zh-TW', 'en', 'jp'];
            if (in_array($data['locale'], $validLocales)) {
                $locale = $data['locale'];
                request()->session()->set('locale', $locale);
            }
        }

        // 处理"记住我"功能 - 15天免登录
        $rememberMe = $data['remember_me'] ?? false;
        $tokenExpire = $rememberMe ? 15 * 24 * 3600 : null; // 15天或默认

        // 生成带自定义过期时间的token
        $userData = $user->toArray();
        if ($tokenExpire) {
            $userData['token_expire'] = time() + $tokenExpire;
        }
        $userData['token_time'] = time();

        // 使用自定义过期时间编码token
        // ✅ 修复：添加容错处理，优先从配置读取，否则使用默认值
        $config = admin_config('admin.token') ?: config('admin.token');
        if (!$config) {
            // 默认配置（如果配置文件不存在）
            $config = [
                'key' => 'gkAdminTokenKey',  // 16位密钥
                'unique' => true,
                'expire' => 7 * 24 * 3600,   // 7天
            ];
        }
        $key = $config['key'];
        $unique = $config['unique'];
        $pk = $user->getKeyName();

        $token = openssl_encrypt(json_encode($userData), 'AES-128-ECB', $key);
        if($token === false){
            throw new \Exception('token生成失败');
        }

        // 保存token到缓存
        $driver = new \addons\webman\token\driver\Cache();
        $driver->set($token, $tokenExpire ?: $config['expire']);

        if ($unique && isset($userData[$pk])) {
            $driver->setLastToken($userData[$pk], $token, $tokenExpire ?: $config['expire']);
        }

        return message_success(admin_trans('login.success'))->data([
            'token' => $token,
            'locale' => $locale, // 返回locale给前端，让前端设置cookie
            'remember_me' => $rememberMe, // 返回记住我状态
        ]);
    }

    /**
     * 获取验证码
     * @return Response
     */
    public function captcha(): Response
    {
        $cacheKey = request()->getRealIp() . date('Y-m-d');
        $errorNum = Cache::get($cacheKey);
        $captcha = Container::getInstance()->captcha->create();
        $captcha['verification'] = $errorNum > 3;
        return Response::success($captcha);
    }

    /**
     * 退出登录
     * @return Message
     */
    public function logout(): Message
    {
        Token::logout();
        $permissionKey = 'ADMIN_PERMISSIONS_' . Admin::id();
        Cache::delete($permissionKey);

        // 返回清理指令，让前端清理记住我数据和token
        return message_success(admin_trans('login.logout'))->data([
            'clear_storage' => true, // 通知前端清理localStorage和Cookie
        ]);
    }

    /**
     * 获取验证码
     * @return Response
     */
    public function totalInfo(): Response
    {
        $request = Request::input();
        $type = $request['type'] ?? '';
        $departmentId = $request['department_id'] ?? '';
        $playerId = $request['player_id'] ?? '';
        $adminUserId = $request['admin_user_id'] ?? '';
        $exAdminFilter = $request['ex_admin_filter'] ?? [];
        $data = [];
        switch ($type) {
            case 'PlayerGameLog':
                $parentPlayerId = $request['parent_player_id'] ?? 0;
                $agentPlayerId = $request['agent_player_id'] ?? 0;
                $query = PlayerGameLog::query();
                if (!empty($departmentId)) {
                    $query->where('department_id', $departmentId);
                }
                if (!empty($exAdminFilter['created_at_start'])) {
                    $query->where('created_at', '>=', $exAdminFilter['created_at_start']);
                }
                if (!empty($exAdminFilter['created_at_end'])) {
                    $query->where('created_at', '<=', $exAdminFilter['created_at_end']);
                }
                if (!empty($exAdminFilter['created_at_start'])) {
                    $query->where('created_at', '>=', $exAdminFilter['created_at_start']);
                }
                if (!empty($exAdminFilter['department_id'])) {
                    $query->where('department_id', $exAdminFilter['department_id']);
                }
                if (!empty($exAdminFilter['action'])) {
                    $query->where('action', $exAdminFilter['action']);
                }
                if (!empty($parentPlayerId)) {
                    $query->where('parent_player_id', $parentPlayerId);
                }
                if (!empty($agentPlayerId)) {
                    $query->where('agent_player_id', $agentPlayerId);
                }
                if (!empty($exAdminFilter['action_type'])) {
                    switch ($exAdminFilter['action_type']) {
                        case 'admin':
                            $query->where('user_id', '!=', 0)->where('is_system', 0);
                            break;
                        case 'system':
                            $query->where('is_system', 1);
                            break;
                        case 'player':
                            $query->where('is_system', 0)->where('user_id', 0);
                            break;
                    }
                }
                if (!empty($exAdminFilter['machine'])) {
                    $query->whereHas('machine', function ($query) use ($exAdminFilter) {
                        if (!empty($exAdminFilter['machine']['machineLabel']['name'])) {
                            $query->whereHas('machineLabel', function ($query) use ($exAdminFilter) {
                                $query->where('name', 'like',
                                    '%' . $exAdminFilter['machine']['machineLabel']['name'] . '%');
                            });
                        }
                        if (!empty($exAdminFilter['machine']['code'])) {
                            $query->where('code', $exAdminFilter['machine']['code']);
                        }
                        if (!empty($exAdminFilter['machine']['cate_id'])) {
                            $query->whereIn('cate_id', $exAdminFilter['machine']['cate_id']);
                        }
                        if (!empty($exAdminFilter['machine']['producer_id'])) {
                            $query->where('producer_id', $exAdminFilter['machine']['producer_id']);
                        }
                    });
                }
                if (!empty($exAdminFilter['player']['uuid'])) {
                    $query->whereHas('player', function ($query) use ($exAdminFilter) {
                        $query->where('uuid', $exAdminFilter['player']['uuid']);
                    });
                }

                if (isset($exAdminFilter['date_type'])) {
                    $query->where(getDateWhere($exAdminFilter['date_type'], 'created_at'));
                }

                if (!empty($exAdminFilter['recommend_id'])) {
                    $recommendId = Player::query()->where('uuid', 'like',
                        '%' . $exAdminFilter['recommend_id'] . '%')->value('id');
                    $query->whereHas('player', function ($query) use ($recommendId) {
                        if ($recommendId) {
                            $query->where('recommend_id', $recommendId);
                        } else {
                            $query->where(function ($query) {
                                $query->where('recommend_id', 0)
                                    ->orWhereNull('recommend_id');
                            });
                        }
                    });
                }
                if (isset($exAdminFilter['search_type'])) {
                    $query->whereHas('player', function ($query) use ($exAdminFilter) {
                        $query->where('is_test', $exAdminFilter['search_type']);
                    });
                }
                $totalData = $query->selectRaw('sum(game_amount) as total_game_amount, sum(turn_point) as total_turn_point, sum(pressure) as total_pressure, sum(score) as total_score,sum(if(`game_amount`<0,`game_amount`,0)) as total_open_amount,sum(if(`game_amount`>0,`game_amount`,0)) as total_wash_amount, sum(chip_amount) as total_chip_amount')->first();
                $data = [
                    [
                        'title' => admin_trans('player_game_log.total_data.total_game_amount'),
                        'number' => !empty($totalData['total_game_amount']) ? floatval($totalData['total_game_amount']) : 0,
                        'prefix' => '',
                        'suffix' => ''
                    ],
                    [
                        'title' => admin_trans('player_game_log.total_data.total_chip_amount'),
                        'number' => !empty($totalData['total_chip_amount']) ? floatval($totalData['total_chip_amount']) : 0,
                        'prefix' => '',
                        'suffix' => ''
                    ],
                    [
                        'title' => admin_trans('player_game_log.total_data.total_open_amount'),
                        'number' => !empty($totalData['total_open_amount']) ? floatval($totalData['total_open_amount']) : 0,
                        'prefix' => '',
                        'suffix' => ''
                    ],
                    [
                        'title' => admin_trans('player_game_log.total_data.total_wash_amount'),
                        'number' => !empty($totalData['total_wash_amount']) ? floatval($totalData['total_wash_amount']) : 0,
                        'prefix' => '',
                        'suffix' => ''
                    ],
                    [
                        'title' => admin_trans('player_game_log.total_data.total_pressure'),
                        'number' => !empty($totalData['total_pressure']) ? floatval($totalData['total_pressure']) : 0,
                        'prefix' => '',
                        'suffix' => ''
                    ],
                    [
                        'title' => admin_trans('player_game_log.total_data.total_score'),
                        'number' => !empty($totalData['total_score']) ? floatval($totalData['total_score']) : 0,
                        'prefix' => '',
                        'suffix' => ''
                    ],
                    [
                        'title' => admin_trans('player_game_log.total_data.total_turn_point'),
                        'number' => !empty($totalData['total_turn_point']) ? floatval($totalData['total_turn_point']) : 0,
                        'prefix' => '',
                        'suffix' => ''
                    ],
                ];
                break;
            case 'PlayGameRecord':
                $query = PlayGameRecord::query();

                // 1. 代理后台：只统计该代理下级店家的玩家数据
                if (!empty($adminUserId)) {
                    /** @var \addons\webman\model\AdminUser $adminUser */
                    $adminUser = \addons\webman\model\AdminUser::query()->find($adminUserId);

                    if ($adminUser && $adminUser->type === \addons\webman\model\AdminUser::TYPE_AGENT) {
                        // 代理：获取该代理下所有店家的ID
                        $storeIds = $adminUser->childStores()
                            ->where('type', \addons\webman\model\AdminUser::TYPE_STORE)
                            ->pluck('id');
                        // 获取这些店家的所有玩家ID
                        $playerIds = Player::query()
                            ->whereIn('store_admin_id', $storeIds)
                            ->pluck('id');
                        // 只查询这些玩家的游戏记录
                        $query->whereIn('player_id', $playerIds);
                    } elseif ($adminUser && $adminUser->type === \addons\webman\model\AdminUser::TYPE_STORE) {
                        // 店家：只统计自己的玩家数据
                        $playerIds = Player::query()
                            ->where('store_admin_id', $adminUser->id)
                            ->pluck('id');
                        $query->whereIn('player_id', $playerIds);
                    } elseif (!empty($departmentId)) {
                        // 渠道后台：按部门过滤（与列表口径一致，勿统计全站）
                        $query->where('department_id', $departmentId);
                    }
                }
                // 2. 子站后台：通过 department_id 过滤
                elseif (!empty($departmentId)) {
                    $query->where('department_id', $departmentId);
                }
                // 3. 旧逻辑：通过玩家ID过滤（推广员相关）
                elseif (!empty($playerId)) {
                    /** @var Player $player */
                    $player = Player::query()->find($playerId);
                    if (!empty($player->recommend_id)) {
                        $query->where('parent_player_id', $playerId);
                    } else {
                        $query->where('agent_player_id', $playerId);
                    }
                }

                if (!empty($exAdminFilter['created_at_start'])) {
                    $query->where('created_at', '>=', $exAdminFilter['created_at_start']);
                }
                if (!empty($exAdminFilter['created_at_end'])) {
                    $query->where('created_at', '<=', $exAdminFilter['created_at_end']);
                }
                if (!empty($exAdminFilter['platform_id'])) {
                    $query->where('platform_id', $exAdminFilter['platform_id']);
                }
                if (!empty($exAdminFilter['department_id'])) {
                    $query->where('department_id', $exAdminFilter['department_id']);
                }
                if (!empty($exAdminFilter['game_code'])) {
                    $query->where('game_code', $exAdminFilter['game_code']);
                }
                if (!empty($exAdminFilter['order_no'])) {
                    $query->where('order_no', $exAdminFilter['order_no']);
                }
                if (!empty($exAdminFilter['player_uuid'])) {
                    $query->where('player_uuid', 'like', $exAdminFilter['player_uuid'] . '%');
                }
                if (!empty($exAdminFilter['player_name'])) {
                    $query->whereHas('player', function ($query) use ($exAdminFilter) {
                        $query->where('name', 'like', '%' . $exAdminFilter['player_name'] . '%');
                    });
                }
                if (!empty($exAdminFilter['player_phone'])) {
                    $query->whereHas('player', function ($query) use ($exAdminFilter) {
                        $query->where('phone', 'like', '%' . $exAdminFilter['player_phone'] . '%');
                    });
                }
                // 支持嵌套格式筛选条件（代理/店家后台使用）
                if (!empty($exAdminFilter['player']['uuid'])) {
                    $query->whereHas('player', function ($query) use ($exAdminFilter) {
                        $query->where('uuid', 'like', $exAdminFilter['player']['uuid'] . '%');
                    });
                }
                if (!empty($exAdminFilter['player']['name'])) {
                    $query->whereHas('player', function ($query) use ($exAdminFilter) {
                        $query->where('name', 'like', '%' . $exAdminFilter['player']['name'] . '%');
                    });
                }
                if (isset($exAdminFilter['date_type'])) {
                    $query->where(getDateWhere($exAdminFilter['date_type'], 'created_at'));
                }
                if (!empty($exAdminFilter['action_at_start'])) {
                    $query->where('platform_action_at', '>=', $exAdminFilter['action_at_start']);
                }
                if (!empty($exAdminFilter['action_at_end'])) {
                    $query->where('platform_action_at', '<=', $exAdminFilter['action_at_end']);
                }
                if (isset($exAdminFilter['search_type'])) {
                    $query->whereHas('player', function ($query) use ($exAdminFilter) {
                        $query->where('player_source', $exAdminFilter['search_type']);
                    });
                }
                // ⭐ 结算状态筛选（应用于统计查询）
                if (isset($exAdminFilter['settlement_status']) && $exAdminFilter['settlement_status'] !== '' && $exAdminFilter['settlement_status'] !== null) {
                    $query->where('settlement_status', $exAdminFilter['settlement_status']);
                }
                // 店家筛选（应用于统计查询）
                if (!empty($exAdminFilter['store_id'])) {
                    $storePlayerIds = Player::query()->where('store_admin_id', $exAdminFilter['store_id'])->pluck('id');
                    $query->whereIn('player_id', $storePlayerIds);
                } elseif (!empty($exAdminFilter['player']['store_admin_id'])) {
                    $query->whereHas('player', function ($q) use ($exAdminFilter) {
                        $q->where('store_admin_id', $exAdminFilter['player']['store_admin_id']);
                    });
                }
                // 状态筛选（店家后台使用）
                if (isset($exAdminFilter['status']) && $exAdminFilter['status'] != null) {
                    $query->where('status', $exAdminFilter['status']);
                }

                // ✅ 分状态统计
                $settledData = (clone $query)->where('settlement_status', PlayGameRecord::SETTLEMENT_STATUS_SETTLED)
                    ->selectRaw('sum(bet) as total_bet, sum(diff) as total_diff, sum(reward) as total_reward, count(*) as count')->first();
                $unsettledData = (clone $query)->where('settlement_status', PlayGameRecord::SETTLEMENT_STATUS_UNSETTLED)
                    ->selectRaw('sum(bet) as total_bet, sum(diff) as total_diff, count(*) as count')->first();
                $cancelledData = (clone $query)->where('settlement_status', PlayGameRecord::SETTLEMENT_STATUS_CANCELLED)
                    ->selectRaw('sum(bet) as total_bet, count(*) as count')->first();
                // ✅ 反水 / 推广红利统计（随当前筛选口径合计，与列表反水列一致）
                $cashbackData = (clone $query)
                    ->selectRaw('sum(cashback_amount) as total_cashback, sum(parent_cashback_amount) as total_parent_cashback')
                    ->first();

                // 总投注/总盈亏 = 已结算 + 未结算
                $totalBet = floatval($settledData['total_bet'] ?? 0) + floatval($unsettledData['total_bet'] ?? 0);
                $totalDiff = floatval($settledData['total_diff'] ?? 0) + floatval($unsettledData['total_diff'] ?? 0);
                $totalCount = intval($settledData['count'] ?? 0) + intval($unsettledData['count'] ?? 0);

                $data = [
                    [
                        'title' => '总投注',
                        'number' => $totalBet,
                        'prefix' => '',
                        'suffix' => '(' . $totalCount . '笔)'
                    ],
                    [
                        'title' => '总盈亏',
                        'number' => $totalDiff,
                        'prefix' => '',
                        'suffix' => ''
                    ],
                    [
                        'title' => '已结算奖励',
                        'number' => !empty($settledData['total_reward']) ? floatval($settledData['total_reward']) : 0,
                        'prefix' => '',
                        'suffix' => ''
                    ],
                    [
                        'title' => '未结算投注',
                        'number' => !empty($unsettledData['total_bet']) ? floatval($unsettledData['total_bet']) : 0,
                        'prefix' => '',
                        'suffix' => '(' . ($unsettledData['count'] ?? 0) . '笔)'
                    ],
                    [
                        'title' => '已取消投注',
                        'number' => !empty($cancelledData['total_bet']) ? floatval($cancelledData['total_bet']) : 0,
                        'prefix' => '',
                        'suffix' => '(' . ($cancelledData['count'] ?? 0) . '笔)'
                    ],
                    [
                        'title' => admin_trans('play_game_record.all_cashback_amount'),
                        'number' => floatval($cashbackData['total_cashback'] ?? 0),
                        'prefix' => '',
                        'suffix' => ''
                    ],
                    [
                        'title' => admin_trans('play_game_record.all_parent_cashback_amount'),
                        'number' => floatval($cashbackData['total_parent_cashback'] ?? 0),
                        'prefix' => '',
                        'suffix' => ''
                    ]
                ];
                break;
            case 'MachineReport':
                // 由 player_game_log 实时聚合（machine_report 的 PlayerGameLog::booted 累加链路已失效）
                $rows = MachineReportAggregator::build($exAdminFilter, function ($query, $table) use ($departmentId) {
                    (new MachineReport())->applyDataAuthTo($query, $table);
                    if (!empty($departmentId)) {
                        $query->where($table . '.department_id', $departmentId);
                    }
                })->get();

                $openAmountTotal = floatval($rows->sum('open_amount'));
                $washAmountTotal = floatval($rows->sum('wash_amount'));
                $totalAmount = floatval($rows->sum('total_amount'));
                // 三张卡片标签是「押分/得分/押得盈亏」，必须与列表同名列同口径：
                // 取 total_pressure/total_score/total_diff（押分、得分、押分-得分），
                // 不能取 open_point/wash_point（那是机台上分/下分，另一个口径，两者数值不同）
                $pressureTotal = floatval($rows->sum('total_pressure'));
                $scoreTotal = floatval($rows->sum('total_score'));
                $diffTotal = floatval($rows->sum('total_diff'));
                $totalActivityAmount = floatval($rows->sum('activity_amount'));
                $totalLotteryAmount = floatval($rows->sum('lottery_amount'));
                // 实际盈亏 = (上点 - 下点) - 活动点数 - 彩金
                $totalActualWinLoss = ($totalAmount + $totalActivityAmount) * -1 - $totalLotteryAmount;
                $data = [
                    [
                        'title' => admin_trans('machine_report.open_amount_total'),
                        'number' => $openAmountTotal,
                        'prefix' => '',
                        'suffix' => ''
                    ],
                    [
                        'title' => admin_trans('machine_report.wash_amount_total'),
                        'number' => $washAmountTotal,
                        'prefix' => '',
                        'suffix' => ''
                    ],
                    [
                        'title' => admin_trans('machine_report.total_amount_total'),
                        'number' => $totalAmount,
                        'prefix' => '',
                        'suffix' => ''
                    ],
                    [
                        'title' => admin_trans('machine_report.open_point_total'),
                        'number' => $pressureTotal,
                        'prefix' => '',
                        'suffix' => ''
                    ],
                    [
                        'title' => admin_trans('machine_report.wash_point_total'),
                        'number' => $scoreTotal,
                        'prefix' => '',
                        'suffix' => ''
                    ],
                    [
                        'title' => admin_trans('machine_report.total_point_total'),
                        'number' => $diffTotal,
                        'prefix' => '',
                        'suffix' => ''
                    ],
                    [
                        'title' => admin_trans('machine_report.total_activity_amount'),
                        'number' => $totalActivityAmount,
                        'prefix' => '',
                        'suffix' => ''
                    ],
                    [
                        'title' => admin_trans('machine_report.total_lottery_amount'),
                        'number' => $totalLotteryAmount,
                        'prefix' => '',
                        'suffix' => ''
                    ],
                    [
                        'title' => admin_trans('machine_report.total_actual_win_loss'),
                        'number' => $totalActualWinLoss,
                        'prefix' => '',
                        'suffix' => ''
                    ],
                ];
                break;
            case 'PlayerReport':
                // ⚡ 只统计已结算的游戏记录（与 ChannelPlayerReportController 保持一致）
                $playGameRecordBaseQuery = PlayGameRecord::query()
                    ->where('play_game_record.settlement_status', PlayGameRecord::SETTLEMENT_STATUS_SETTLED)
                    ->when(!empty($exAdminFilter['uuid']) || !empty($exAdminFilter['real_name']) || !empty($exAdminFilter['phone']) || !empty($exAdminFilter['recommend_promoter']['name']) || (!empty($exAdminFilter['search_is_promoter']) && in_array($exAdminFilter['search_is_promoter'],
                                [
                                    0,
                                    1
                                ])) || !empty($exAdminFilter['department_id']) || !empty($exAdminFilter['search_type']) || !empty($exAdminFilter['store_id']),
                        function (Builder $q) use ($exAdminFilter) {
                            $q->leftjoin('player', 'play_game_record.player_id', '=', 'player.id');
                        });
                $playerDeliveryRecordBaseQuery = PlayerDeliveryRecord::query()->leftjoin('player',
                    'player_delivery_record.player_id', '=', 'player.id');
                if (!empty($exAdminFilter)) {
                    if (!empty($exAdminFilter['uuid'])) {
                        $playGameRecordBaseQuery->where('player.uuid', 'like', '%' . $exAdminFilter['uuid'] . '%');
                    }
                    if (!empty($exAdminFilter['real_name'])) {
                        $playGameRecordBaseQuery->where('player.real_name', 'like',
                            '%' . $exAdminFilter['real_name'] . '%');
                        $playerDeliveryRecordBaseQuery->where('player.real_name', 'like',
                            '%' . $exAdminFilter['real_name'] . '%');
                    }
                    if (!empty($exAdminFilter['phone'])) {
                        $playGameRecordBaseQuery->where('player.phone', 'like', '%' . $exAdminFilter['phone'] . '%');
                        $playerDeliveryRecordBaseQuery->where('player.phone', 'like',
                            '%' . $exAdminFilter['phone'] . '%');
                    }
                    if (!empty($exAdminFilter['recommend_promoter']['name'])) {
                        // ⚡ 性能优化：使用 JOIN 替代三层嵌套 whereHas

                        $playGameRecordBaseQuery->leftjoin('player as rp', 'play_game_record.parent_player_id', '=',
                            'rp.id')
                            ->where(function ($q) use ($exAdminFilter) {
                                $q->where('rp.uuid', 'like', '%' . $exAdminFilter['recommend_promoter']['name'] . '%')
                                    ->orWhere('rp.name', 'like',
                                        '%' . $exAdminFilter['recommend_promoter']['name'] . '%');
                            });

                        // 充提记录：player → player_promoter → player (推广员信息)
                        $playerDeliveryRecordBaseQuery
                            ->leftJoin('player_promoter as pp', 'player.recommend_id', '=', 'pp.player_id')
                            ->leftJoin('player as promoter_player', 'pp.player_id', '=', 'promoter_player.id')
                            ->where(function ($q) use ($exAdminFilter) {
                                $q->where('promoter_player.uuid', 'like', '%' . $exAdminFilter['recommend_promoter']['name'] . '%')
                                    ->orWhere('promoter_player.name', 'like',
                                        '%' . $exAdminFilter['recommend_promoter']['name'] . '%');
                            });
                    }
                    if (!empty($exAdminFilter['search_is_promoter']) && in_array($exAdminFilter['search_is_promoter'],
                            [0, 1])) {
                        // ⚡ 性能优化：直接使用 WHERE，不使用 whereHas（已有 leftJoin）
                        $playGameRecordBaseQuery->where('player.is_promoter', $exAdminFilter['search_is_promoter']);
                        $playerDeliveryRecordBaseQuery->where('player.is_promoter',
                            $exAdminFilter['search_is_promoter']);
                    }
                    if (!empty($exAdminFilter['department_id'])) {
                        $playGameRecordBaseQuery->where('play_game_record.department_id',
                            $exAdminFilter['department_id']);
                        $playerDeliveryRecordBaseQuery->where('player.department_id', $exAdminFilter['department_id']);
                    }
                    if (!empty($exAdminFilter['search_type'])) {
                        $playGameRecordBaseQuery->where('player.is_test', $exAdminFilter['search_type']);
                        $playerDeliveryRecordBaseQuery->where('player.is_test', $exAdminFilter['search_type']);
                    }
                    if (!empty($exAdminFilter['store_id'])) {
                        $playGameRecordBaseQuery->where('player.store_admin_id', $exAdminFilter['store_id']);
                        $playerDeliveryRecordBaseQuery->where('player.store_admin_id', $exAdminFilter['store_id']);
                    }
                }
                if (!empty($exAdminFilter)) {
                    if (!empty($exAdminFilter['created_at_start'])) {
                        $playGameRecordBaseQuery->where('play_game_record.created_at', '>=',
                            $exAdminFilter['created_at_start']);
                        $playerDeliveryRecordBaseQuery->where('player_delivery_record.created_at', '>=',
                            $exAdminFilter['created_at_start']);
                    }
                    if (!empty($exAdminFilter['created_at_end'])) {
                        $playGameRecordBaseQuery->where('play_game_record.created_at', '<=',
                            $exAdminFilter['created_at_end']);
                        $playerDeliveryRecordBaseQuery->where('player_delivery_record.created_at', '<=',
                            $exAdminFilter['created_at_end']);
                    }
                    if (!empty($exAdminFilter['type'])) {
                        $playerDeliveryRecordBaseQuery->where('player_delivery_record.type', $exAdminFilter['type']);
                    }
                    if (isset($exAdminFilter['date_type'])) {
                        $playGameRecordBaseQuery->where(getDateWhere($exAdminFilter['date_type'],
                            'play_game_record.created_at'));
                        $playerDeliveryRecordBaseQuery->where(getDateWhere($exAdminFilter['date_type'],
                            'player_delivery_record.created_at'));
                    }
                }
                // ⚡ 性能优化：合并 15 个独立 SUM 查询为 2 个聚合查询（提升 10-15 倍性能）
                // 参考：ChannelPlayerReportController 的优化实现

                // 1️⃣ 游戏记录聚合查询（1 次查询替代 2 次）
                $gameStats = $playGameRecordBaseQuery
                    ->selectRaw('
                        SUM(bet) as bet_total,
                        SUM(diff) as diff_total
                    ')
                    ->first();

                $summaryData['bet_total'] = $gameStats?->bet_total ?? 0;
                $summaryData['diff_total'] = $gameStats?->diff_total ?? 0;

                // 2️⃣ 充提记录聚合查询（1 次查询替代 13 次）
                $deliveryStats = $playerDeliveryRecordBaseQuery->clone()
                    ->selectRaw("
                        SUM(CASE WHEN player_delivery_record.type = " . PlayerDeliveryRecord::TYPE_RECHARGE . "
                            AND player_delivery_record.source IN ('self_recharge', 'gb_recharge')
                            THEN player_delivery_record.amount ELSE 0 END) as self_recharge_total,
                        SUM(CASE WHEN player_delivery_record.type = " . PlayerDeliveryRecord::TYPE_RECHARGE . "
                            AND player_delivery_record.source = 'artificial_recharge'
                            THEN player_delivery_record.amount ELSE 0 END) as artificial_recharge_total,
                        SUM(CASE WHEN player_delivery_record.type = " . PlayerDeliveryRecord::TYPE_WITHDRAWAL . "
                            AND player_delivery_record.source IN ('channel_withdrawal', 'gb_withdrawal')
                            AND player_delivery_record.withdraw_status = " . PlayerWithdrawRecord::STATUS_SUCCESS . "
                            THEN player_delivery_record.amount ELSE 0 END) as channel_withdrawal_total,
                        SUM(CASE WHEN player_delivery_record.type = " . PlayerDeliveryRecord::TYPE_WITHDRAWAL . "
                            AND player_delivery_record.source = 'artificial_withdrawal'
                            AND player_delivery_record.withdraw_status = " . PlayerWithdrawRecord::STATUS_SUCCESS . "
                            THEN player_delivery_record.amount ELSE 0 END) as artificial_withdrawal_total,
                        SUM(CASE WHEN player_delivery_record.type = " . PlayerDeliveryRecord::TYPE_PRESENT_IN . "
                            THEN player_delivery_record.amount ELSE 0 END) as coin_withdraw_total,
                        SUM(CASE WHEN player_delivery_record.type = " . PlayerDeliveryRecord::TYPE_PRESENT_OUT . "
                            THEN player_delivery_record.amount ELSE 0 END) as coin_transfer_total,
                        SUM(CASE WHEN player_delivery_record.type = " . PlayerDeliveryRecord::TYPE_MACHINE_UP . "
                            THEN player_delivery_record.amount ELSE 0 END) as machine_up_total,
                        SUM(CASE WHEN player_delivery_record.type = " . PlayerDeliveryRecord::TYPE_MACHINE_DOWN . "
                            THEN player_delivery_record.amount ELSE 0 END) as machine_down_total,
                        SUM(CASE WHEN player_delivery_record.type IN (" .
                            PlayerDeliveryRecord::TYPE_ACTIVITY_BONUS . "," .
                            PlayerDeliveryRecord::TYPE_LOTTERY_TICKET_REWARD . "," .
                            PlayerDeliveryRecord::TYPE_RED_PACKET_REWARD . ")
                            THEN player_delivery_record.amount ELSE 0 END) as activity_total,
                        SUM(CASE WHEN player_delivery_record.type = " . PlayerDeliveryRecord::TYPE_LOTTERY . "
                            THEN player_delivery_record.amount ELSE 0 END) as lottery_total,
                        SUM(CASE WHEN player_delivery_record.type = " . PlayerDeliveryRecord::TYPE_MODIFIED_AMOUNT_ADD . "
                            THEN player_delivery_record.amount ELSE 0 END) as modified_total,
                        SUM(CASE WHEN player_delivery_record.type = " . PlayerDeliveryRecord::TYPE_MACHINE . "
                            THEN player_delivery_record.amount ELSE 0 END) as machine_chip_total
                    ")
                    ->first();

                $summaryData['self_recharge_total'] = $deliveryStats?->self_recharge_total ?? 0;
                $summaryData['artificial_recharge_total'] = $deliveryStats?->artificial_recharge_total ?? 0;
                $summaryData['channel_withdrawal_total'] = ($deliveryStats?->channel_withdrawal_total ?? 0) * -1;
                $summaryData['artificial_withdrawal_total'] = ($deliveryStats?->artificial_withdrawal_total ?? 0) * -1;
                $summaryData['coin_withdraw_total'] = $deliveryStats?->coin_withdraw_total ?? 0;
                $summaryData['coin_transfer_total'] = $deliveryStats?->coin_transfer_total ?? 0;
                $summaryData['machine_up_total'] = $deliveryStats?->machine_up_total ?? 0;
                $summaryData['machine_down_total'] = $deliveryStats?->machine_down_total ?? 0;
                $summaryData['activity_total'] = $deliveryStats?->activity_total ?? 0;
                $summaryData['lottery_total'] = $deliveryStats?->lottery_total ?? 0;
                $summaryData['modified_total'] = $deliveryStats?->modified_total ?? 0;
                $summaryData['machine_chip_total'] = $deliveryStats?->machine_chip_total ?? 0;

                // 计算衍生数据
                $summaryData['total_diff'] = $summaryData['machine_down_total'] - $summaryData['machine_up_total'] + $summaryData['diff_total'] + $summaryData['activity_total'] + $summaryData['lottery_total'] + $summaryData['modified_total'];
                $summaryData['total_amount'] = $summaryData['self_recharge_total'] + $summaryData['artificial_recharge_total'] + $summaryData['machine_chip_total'] + $summaryData['channel_withdrawal_total'] + $summaryData['artificial_withdrawal_total'];

                $data = [
                    [
                        'title' => admin_trans('player.self_recharge_total'),
                        'number' => $summaryData['self_recharge_total'] ?? 0,
                        'prefix' => '',
                        'suffix' => ''
                    ],
                    [
                        'title' => admin_trans('player.artificial_recharge_total'),
                        'number' => $summaryData['artificial_recharge_total'] ?? 0,
                        'prefix' => '',
                        'suffix' => ''
                    ],
                    [
                        'title' => admin_trans('player.coin_transfer'),
                        'number' => $summaryData['coin_transfer_total'] ?? 0,
                        'prefix' => '',
                        'suffix' => ''
                    ],
                    [
                        'title' => admin_trans('player.channel_withdrawal_total'),
                        'number' => $summaryData['channel_withdrawal_total'] ?? 0,
                        'prefix' => '',
                        'suffix' => ''
                    ],
                    [
                        'title' => admin_trans('player.artificial_withdrawal_total'),
                        'number' => $summaryData['artificial_withdrawal_total'] ?? 0,
                        'prefix' => '',
                        'suffix' => ''
                    ],
                    [
                        'title' => admin_trans('player.coin_withdraw'),
                        'number' => $summaryData['coin_withdraw_total'] ?? 0,
                        'prefix' => '',
                        'suffix' => ''
                    ],
                    [
                        'title' => admin_trans('player.bet_total'),
                        'number' => $summaryData['bet_total'] ?? 0,
                        'prefix' => '',
                        'suffix' => ''
                    ],
                    [
                        'title' => admin_trans('player.diff_total'),
                        'number' => $summaryData['diff_total'] ?? 0,
                        'prefix' => '',
                        'suffix' => ''
                    ],
                    [
                        'title' => admin_trans('player.total_amount'),
                        'number' => $summaryData['total_amount'] ?? 0,
                        'prefix' => '',
                        'suffix' => ''
                    ],
                    [
                        'title' => admin_trans('player_game_log.total_data.total_open_point'),
                        'number' => $summaryData['machine_up_total'] ?? 0,
                        'prefix' => '',
                        'suffix' => ''
                    ],
                    [
                        'title' => admin_trans('player_game_log.total_data.total_wash_point'),
                        'number' => $summaryData['machine_down_total'] ?? 0,
                        'prefix' => '',
                        'suffix' => ''
                    ],
                    [
                        'title' => admin_trans('player.lottery_total'),
                        'number' => $summaryData['lottery_total'] ?? 0,
                        'prefix' => '',
                        'suffix' => ''
                    ],
                    [
                        'title' => admin_trans('player.activity_total'),
                        'number' => $summaryData['activity_total'] ?? 0,
                        'prefix' => '',
                        'suffix' => ''
                    ],
                    [
                        'title' => admin_trans('reverse_water.fields.all_diff'),
                        'number' => $summaryData['total_diff'] ?? 0,
                        'prefix' => '',
                        'suffix' => ''
                    ],
                    [
                        'title' => admin_trans('player.modified_total'),
                        'number' => $summaryData['modified_total'] ?? 0,
                        'prefix' => '',
                        'suffix' => ''
                    ],
                ];
                break;
            case 'WithdrawRecord':
                $playerWithdrawRecord = PlayerWithdrawRecord::query();
                if (!empty($exAdminFilter)) {
                    if (!empty($exAdminFilter['currency'])) {
                        $playerWithdrawRecord->whereIn('currency', $exAdminFilter['currency']);
                    }
                    if (!empty($exAdminFilter['created_at_start'])) {
                        $playerWithdrawRecord->where('created_at', '>=', $exAdminFilter['created_at_start']);
                    }
                    if (!empty($exAdminFilter['created_at_end'])) {
                        $playerWithdrawRecord->where('created_at', '<=', $exAdminFilter['created_at_end']);
                    }
                    if (!empty($exAdminFilter['finish_time_start'])) {
                        $playerWithdrawRecord->where('finish_time', '>=', $exAdminFilter['finish_time_start']);
                    }
                    if (!empty($exAdminFilter['finish_time_end'])) {
                        $playerWithdrawRecord->where('finish_time', '<=', $exAdminFilter['finish_time_end']);
                    }
                    if (!empty($exAdminFilter['player_id'])) {
                        $playerWithdrawRecord->where('player_id', $exAdminFilter['player_id']);
                    }
                    if (!empty($exAdminFilter['bank_type'])) {
                        $playerWithdrawRecord->where('bank_type', $exAdminFilter['bank_type']);
                    }
                    if (!empty($exAdminFilter['player']['uuid'])) {
                        $playerWithdrawRecord->whereHas('player', function ($query) use ($exAdminFilter) {
                            $query->where('uuid', 'like', '%' . $exAdminFilter['player']['uuid'] . '%');
                        });
                    }
                    if (!empty($exAdminFilter['department_id'])) {
                        $playerWithdrawRecord->where('department_id', $exAdminFilter['department_id']);
                    }
                    if (!empty($exAdminFilter['type'])) {
                        $playerWithdrawRecord->where('type', $exAdminFilter['type']);
                    }
                    if (isset($exAdminFilter['status']) && $exAdminFilter['status'] != null) {
                        $playerWithdrawRecord->where('status', $exAdminFilter['status']);
                    }
                    if (!empty($exAdminFilter['talk_tradeno'])) {
                        $playerWithdrawRecord->where('talk_tradeno', 'like',
                            '%' . $exAdminFilter['talk_tradeno'] . '%');
                    }
                    if (!empty($exAdminFilter['tradeno'])) {
                        $playerWithdrawRecord->where('tradeno', 'like', '%' . $exAdminFilter['tradeno'] . '%');
                    }
                    if (isset($exAdminFilter['date_type'])) {
                        $playerWithdrawRecord->where(getDateWhere($exAdminFilter['date_type'], 'created_at'));
                    }
                    if (!empty($exAdminFilter['recommend_uuid'])) {
                        $playerWithdrawRecord->whereHas('player.recommend_player',
                            function ($query) use ($exAdminFilter) {
                                $query->where('uuid', 'like', '%' . $exAdminFilter['recommend_uuid'] . '%');
                            });
                    }
                    if (!empty($exAdminFilter['remark'])) {
                        $playerWithdrawRecord->where('remark', 'like', '%' . $exAdminFilter['remark'] . '%');
                    }
                    if (isset($exAdminFilter['search_type'])) {
                        $playerWithdrawRecord->whereHas('player', function ($query) use ($exAdminFilter) {
                            $query->where('is_test', $exAdminFilter['search_type']);
                        });
                    }
                }

                $totalData = $playerWithdrawRecord->selectRaw(
                    'sum(IF(type = 1, point,0)) as total_talk_inmoney,
                            sum(IF(type = 2, point,0)) as total_self_inmoney,
                            sum(IF(type = 3, point,0)) as total_artificial_inmoney,
                            sum(IF(type = 4, point,0)) as total_gb_point,
                            sum(IF(type = 2 and bank_type = 1, money,0)) as total_usdt_inmoney,
                            sum(IF(type = 5, point,0)) as total_coin_inmoney'
                )->first();
                $data = [
                    [
                        'title' => admin_trans('player_withdraw_record.total_data.total_talk_inmoney'),
                        'number' => $totalData['total_talk_inmoney'] ?? 0,
                        'prefix' => '',
                        'suffix' => ''
                    ],
                    [
                        'title' => admin_trans('player_withdraw_record.total_data.total_self_inmoney'),
                        'number' => $totalData['total_self_inmoney'] ?? 0,
                        'prefix' => '',
                        'suffix' => ''
                    ],
                    [
                        'title' => admin_trans('player_withdraw_record.total_data.total_artificial_inmoney'),
                        'number' => $totalData['total_artificial_inmoney'] ?? 0,
                        'prefix' => '',
                        'suffix' => ''
                    ],
                    [
                        'title' => admin_trans('player_withdraw_record.total_data.total_gb_point'),
                        'number' => $totalData['total_gb_point'] ?? 0,
                        'prefix' => '',
                        'suffix' => ''
                    ],
                    [
                        'title' => admin_trans('player_withdraw_record.total_data.total_usdt_inmoney'),
                        'number' => $totalData['total_usdt_inmoney'] ?? 0,
                        'prefix' => '',
                        'suffix' => ''
                    ],
                    [
                        'title' => admin_trans('player_withdraw_record.total_data.total_coin_inmoney'),
                        'number' => $totalData['total_coin_inmoney'] ?? 0,
                        'prefix' => '',
                        'suffix' => ''
                    ],
                ];
                break;
            case 'RechargeRecord':
                $playerRechargeRecord = PlayerRechargeRecord::query();
                if (!empty($exAdminFilter)) {
                    if (!empty($exAdminFilter['remark'])) {
                        $playerRechargeRecord->where('remark', 'like', "%{$exAdminFilter['remark']}%");
                    }
                    if (!empty($exAdminFilter['created_at_start'])) {
                        $playerRechargeRecord->where('created_at', '>=', $exAdminFilter['created_at_start']);
                    }
                    if (!empty($exAdminFilter['created_at_end'])) {
                        $playerRechargeRecord->where('created_at', '<=', $exAdminFilter['created_at_end']);
                    }
                    if (!empty($exAdminFilter['finish_time_start'])) {
                        $playerRechargeRecord->where('finish_time', '>=', $exAdminFilter['finish_time_start']);
                    }
                    if (!empty($exAdminFilter['finish_time_end'])) {
                        $playerRechargeRecord->where('finish_time', '<=', $exAdminFilter['finish_time_end']);
                    }
                    if (!empty($exAdminFilter['player_id'])) {
                        $playerRechargeRecord->where('player_id', $exAdminFilter['player_id']);
                    }
                    if (!empty($exAdminFilter['player']['uuid'])) {
                        $playerRechargeRecord->whereHas('player', function ($query) use ($exAdminFilter) {
                            $query->where('uuid', 'like', '%' . $exAdminFilter['player']['uuid'] . '%');
                        });
                    }
                    if (!empty($exAdminFilter['channel_recharge_setting']['type'])) {
                        $playerRechargeRecord->whereHas('channel_recharge_setting',
                            function ($query) use ($exAdminFilter) {
                                $query->where('type', $exAdminFilter['channel_recharge_setting']['type']);
                            });
                    }
                    if (!empty($exAdminFilter['department_id'])) {
                        $playerRechargeRecord->where('department_id', $exAdminFilter['department_id']);
                    }
                    if (!empty($exAdminFilter['type'])) {
                        $playerRechargeRecord->where('type', $exAdminFilter['type']);
                    }
                    if (isset($exAdminFilter['status']) && $exAdminFilter['status'] != null) {
                        $playerRechargeRecord->where('status', $exAdminFilter['status']);
                    }
                    if (!empty($exAdminFilter['talk_tradeno'])) {
                        $playerRechargeRecord->where('talk_tradeno', 'like',
                            '%' . $exAdminFilter['talk_tradeno'] . '%');
                    }
                    if (!empty($exAdminFilter['tradeno'])) {
                        $playerRechargeRecord->where('tradeno', 'like', '%' . $exAdminFilter['tradeno'] . '%');
                    }

                    if (isset($exAdminFilter['date_type'])) {
                        $playerRechargeRecord->where(getDateWhere($exAdminFilter['date_type'], 'created_at'));
                    }
                    if (!empty($exAdminFilter['recommend_uuid'])) {
                        $playerRechargeRecord->whereHas('player.recommend_player',
                            function ($query) use ($exAdminFilter) {
                                $query->where('uuid', 'like', '%' . $exAdminFilter['recommend_uuid'] . '%');
                            });
                    }
                    if (isset($exAdminFilter['search_type'])) {
                        $playerRechargeRecord->whereHas('player', function ($query) use ($exAdminFilter) {
                            $query->where('is_test', $exAdminFilter['search_type']);
                        });
                    }
                }
                $totalData = $playerRechargeRecord->selectRaw(
                    "sum(IF(type = 1 and status = 2, point,0)) as total_third_inmoney,
                sum(IF(type = 2 and status = 2, point,0)) as total_self_inmoney,
                sum(IF(type = 3 and status = 2, point,0)) as total_business_inmoney,
                sum(IF(type = 4 and status = 2, point,0)) as total_artificial_inmoney,
                sum(IF(currency = 'USDT' and status = 2, inmoney,0)) as usdt_inmoney,
                sum(IF(type = 5 and status = 2, point,0)) as total_gb_inmoney,
                sum(IF(type = 6 and status = 2, point,0)) as total_machine_inmoney,
                sum(IF(type = 7 and status = 2, point,0)) as total_eh_inmoney
                "
                )->first();
                $data = [
                    [
                        'title' => admin_trans('player_recharge_record.total_data.total_third_inmoney'),
                        'number' => $totalData['total_third_inmoney'] ?? 0,
                        'prefix' => '',
                        'suffix' => ''
                    ],
                    [
                        'title' => admin_trans('player_recharge_record.total_data.total_self_inmoney'),
                        'number' => $totalData['total_self_inmoney'] ?? 0,
                        'prefix' => '',
                        'suffix' => ''
                    ],
                    [
                        'title' => admin_trans('player_recharge_record.total_data.total_artificial_inmoney'),
                        'number' => $totalData['total_artificial_inmoney'] ?? 0,
                        'prefix' => '',
                        'suffix' => ''
                    ],
                    [
                        'title' => admin_trans('player_recharge_record.total_data.total_business_inmoney'),
                        'number' => $totalData['total_business_inmoney'] ?? 0,
                        'prefix' => '',
                        'suffix' => ''
                    ],
                    [
                        'title' => admin_trans('player_recharge_record.total_data.usdt_inmoney'),
                        'number' => $totalData['usdt_inmoney'] ?? 0,
                        'prefix' => '',
                        'suffix' => ''
                    ],
                    [
                        'title' => admin_trans('player_recharge_record.total_data.total_gb_inmoney'),
                        'number' => $totalData['total_gb_inmoney'] ?? 0,
                        'prefix' => '',
                        'suffix' => ''
                    ],
                    [
                        'title' => admin_trans('player_recharge_record.total_data.total_machine_inmoney'),
                        'number' => $totalData['total_machine_inmoney'] ?? 0,
                        'prefix' => '',
                        'suffix' => ''
                    ],
                    [
                        'title' => admin_trans('player_recharge_record.total_data.total_eh_inmoney'),
                        'number' => $totalData['total_eh_inmoney'] ?? 0,
                        'prefix' => '',
                        'suffix' => ''
                    ],
                ];
                break;
            case 'PlayerPresent':
                $playerPresentRecord = PlayerPresentRecord::query();
                if (!empty($exAdminFilter['created_at_start'])) {
                    $playerPresentRecord->where('created_at', '>=', $exAdminFilter['created_at_start']);
                }
                if (!empty($exAdminFilter['created_at_end'])) {
                    $playerPresentRecord->where('created_at', '<=', $exAdminFilter['created_at_end']);
                }
                if (isset($exAdminFilter['user_search_type'])) {
                    $playerPresentRecord->whereHas('user', function ($query) use ($exAdminFilter) {
                        $query->where('is_test', $exAdminFilter['user_search_type']);
                    });
                }
                if (isset($exAdminFilter['player_search_type'])) {
                    $playerPresentRecord->whereHas('player', function ($query) use ($exAdminFilter) {
                        $query->where('is_test', $exAdminFilter['player_search_type']);
                    });
                }
                if (!empty($exAdminFilter['user_id'])) {
                    $playerPresentRecord->where('user_id', '=', $exAdminFilter['user_id']);
                }
                if (!empty($exAdminFilter['player_id'])) {
                    $playerPresentRecord->where('player_id', '=', $exAdminFilter['player_id']);
                }
                $totalData = $playerPresentRecord->selectRaw('sum(IF(type = 2, amount,0)) as total_icon_amount, sum(IF(type = 1, amount,0)) as total_player_amount')->first();
                $data = [
                    [
                        'title' => admin_trans('player_present_record.total_data.total_icon_amount'),
                        'number' => $totalData['total_icon_amount'] ?? 0,
                        'prefix' => '',
                        'suffix' => ''
                    ],
                    [
                        'title' => admin_trans('player_present_record.total_data.total_player_amount'),
                        'number' => $totalData['total_player_amount'] ?? 0,
                        'prefix' => '',
                        'suffix' => ''
                    ]
                ];
                break;
            case 'AgentLottery':
                // 代理后台彩金统计
                /** @var \addons\webman\model\AdminUser $currentAdmin */
                $currentAdmin = Admin::user();

                // 创建基础查询（只包含权限过滤）
                $baseQuery = PlayerLotteryRecord::query()
                    ->whereHas('player', function($query) use ($currentAdmin) {
                        $query->where('agent_admin_id', $currentAdmin->id);
                    });

                // 克隆基础查询用于基础统计（会应用所有筛选条件）
                $query = clone $baseQuery;

                // 应用筛选条件
                if (!empty($exAdminFilter['created_at_start'])) {
                    $query->where('created_at', '>=', $exAdminFilter['created_at_start']);
                }
                if (!empty($exAdminFilter['created_at_end'])) {
                    $query->where('created_at', '<=', $exAdminFilter['created_at_end']);
                }
                if (!empty($exAdminFilter['status'])) {
                    $query->where('status', $exAdminFilter['status']);
                }
                if (!empty($exAdminFilter['lottery_type'])) {
                    $query->where('lottery_type', $exAdminFilter['lottery_type']);
                }
                if (!empty($exAdminFilter['lottery_name'])) {
                    $query->where('lottery_name', 'like', '%' . $exAdminFilter['lottery_name'] . '%');
                }
                if (!empty($exAdminFilter['machine_code'])) {
                    $query->where('machine_code', 'like', '%' . $exAdminFilter['machine_code'] . '%');
                }
                if (!empty($exAdminFilter['machine_name'])) {
                    $query->where('machine_name', 'like', '%' . $exAdminFilter['machine_name'] . '%');
                }
                if (!empty($exAdminFilter['player_phone'])) {
                    $query->where('player_phone', 'like', '%' . $exAdminFilter['player_phone'] . '%');
                }
                if (!empty($exAdminFilter['uuid'])) {
                    $query->where('uuid', $exAdminFilter['uuid']);
                }
                if (!empty($exAdminFilter['search_type'])) {
                    $query->where('is_test', $exAdminFilter['search_type']);
                }
                if (!empty($exAdminFilter['search_is_promoter'])) {
                    $query->where('is_promoter', $exAdminFilter['search_is_promoter']);
                }
                // 所属店家筛选
                if (!empty($exAdminFilter['player']['store_admin_id'])) {
                    $query->whereHas('player', function ($q) use ($exAdminFilter) {
                        $q->where('store_admin_id', $exAdminFilter['player']['store_admin_id']);
                    });
                }
                // 游戏分类筛选
                if (!empty($exAdminFilter['cate_id'])) {
                    $cate_id = $exAdminFilter['cate_id'];
                    $query->whereHas('machine', function ($q) use ($cate_id) {
                        $q->whereIn('cate_id', $cate_id);
                    });
                }
                // 日期类型筛选
                if (isset($exAdminFilter['date_type'])) {
                    $query->where(getDateWhere($exAdminFilter['date_type'], 'created_at'));
                }

                // 统计数据（应用所有筛选条件）
                $totalData = $query->selectRaw('
                    SUM(IF(status = ' . PlayerLotteryRecord::STATUS_UNREVIEWED . ', amount, 0)) as total_unreviewed_amount,
                    SUM(IF(status = ' . PlayerLotteryRecord::STATUS_REJECT . ', amount, 0)) as total_reject_amount,
                    SUM(IF(status = ' . PlayerLotteryRecord::STATUS_PASS . ', amount, 0)) as total_pass_amount,
                    SUM(IF(status = ' . PlayerLotteryRecord::STATUS_COMPLETE . ', amount, 0)) as total_complete_amount,
                    COUNT(*) as total_count
                ')->first();

                // 按游戏类型分组统计（保留权限过滤和时间范围等筛选）
                $jpQuery = clone $baseQuery;
                // 应用筛选条件（排除 status，由下面统一分配）
                if (!empty($exAdminFilter['created_at_start'])) {
                    $jpQuery->where('created_at', '>=', $exAdminFilter['created_at_start']);
                }
                if (!empty($exAdminFilter['created_at_end'])) {
                    $jpQuery->where('created_at', '<=', $exAdminFilter['created_at_end']);
                }
                if (isset($exAdminFilter['date_type'])) {
                    $jpQuery->where(getDateWhere($exAdminFilter['date_type'], 'created_at'));
                }
                if (!empty($exAdminFilter['search_type'])) {
                    $jpQuery->where('is_test', $exAdminFilter['search_type']);
                }

                // 状态筛选：跟随用户选择，未选择时默认只看已完成
                if (!empty($exAdminFilter['status'])) {
                    $jpQuery->where('status', $exAdminFilter['status']);
                } else {
                    $jpQuery->where('status', PlayerLotteryRecord::STATUS_COMPLETE);
                }

                $jpTotalData = $jpQuery->selectRaw('IFNULL(SUM(amount), 0) as total_amount, game_type, lottery_id, lottery_name, lottery_type, lottery_sort')
                    ->groupBy('game_type', 'lottery_id', 'lottery_name', 'lottery_type', 'lottery_sort')
                    ->orderBy('lottery_type')
                    ->orderBy('lottery_sort')
                    ->get();

                $data = [
                    [
                        'title' => admin_trans('player_lottery_record.total_data.total_complete_amount'),
                        'number' => !empty($totalData['total_complete_amount']) ? floatval($totalData['total_complete_amount']) : 0,
                        'prefix' => '',
                        'suffix' => ''
                    ],
                    [
                        'title' => admin_trans('player_lottery_record.total_data.total_pass_amount'),
                        'number' => !empty($totalData['total_pass_amount']) ? floatval($totalData['total_pass_amount']) : 0,
                        'prefix' => '',
                        'suffix' => ''
                    ],
                    [
                        'title' => admin_trans('player_lottery_record.total_data.total_unreviewed_amount'),
                        'number' => !empty($totalData['total_unreviewed_amount']) ? floatval($totalData['total_unreviewed_amount']) : 0,
                        'prefix' => '',
                        'suffix' => ''
                    ],
                    [
                        'title' => admin_trans('player_lottery_record.total_data.total_reject_amount'),
                        'number' => !empty($totalData['total_reject_amount']) ? floatval($totalData['total_reject_amount']) : 0,
                        'prefix' => '',
                        'suffix' => ''
                    ],
                    [
                        'title' => admin_trans('player_lottery_record.total_data.total_count'),
                        'number' => !empty($totalData['total_count']) ? intval($totalData['total_count']) : 0,
                        'prefix' => '',
                        'suffix' => ''
                    ],
                ];

                // 添加游戏类型分组统计
                foreach ($jpTotalData as $value) {
                    // 老虎机类型
                    if ($value->game_type == GameType::TYPE_SLOT) {
                        $data[] = [
                            'title' => $value->lottery_name,
                            'number' => floatval($value->total_amount),
                            'prefix' => admin_trans('game_type.game_type.' . GameType::TYPE_SLOT) . ' - ',
                            'suffix' => ''
                        ];
                    }
                    // 钢珠机类型
                    elseif ($value->game_type == GameType::TYPE_STEEL_BALL) {
                        $data[] = [
                            'title' => $value->lottery_name,
                            'number' => floatval($value->total_amount),
                            'prefix' => admin_trans('game_type.game_type.' . GameType::TYPE_STEEL_BALL) . ' - ',
                            'suffix' => ''
                        ];
                    }
                }

                break;

            case 'StoreLottery':
                // 店家后台彩金统计
                /** @var \addons\webman\model\AdminUser $currentAdmin */
                $currentAdmin = Admin::user();

                // 创建基础查询（只包含权限过滤）- 使用 store_admin_id
                $baseQuery = PlayerLotteryRecord::query()
                    ->whereHas('player', function($query) use ($currentAdmin) {
                        $query->where('store_admin_id', $currentAdmin->id);
                    });

                // 克隆基础查询用于基础统计（会应用所有筛选条件）
                $query = clone $baseQuery;

                // 应用筛选条件
                if (!empty($exAdminFilter['created_at_start'])) {
                    $query->where('created_at', '>=', $exAdminFilter['created_at_start']);
                }
                if (!empty($exAdminFilter['created_at_end'])) {
                    $query->where('created_at', '<=', $exAdminFilter['created_at_end']);
                }
                if (!empty($exAdminFilter['status'])) {
                    $query->where('status', $exAdminFilter['status']);
                }
                if (!empty($exAdminFilter['lottery_type'])) {
                    $query->where('lottery_type', $exAdminFilter['lottery_type']);
                }
                if (!empty($exAdminFilter['lottery_name'])) {
                    $query->where('lottery_name', 'like', '%' . $exAdminFilter['lottery_name'] . '%');
                }
                if (!empty($exAdminFilter['machine_code'])) {
                    $query->where('machine_code', 'like', '%' . $exAdminFilter['machine_code'] . '%');
                }
                if (!empty($exAdminFilter['machine_name'])) {
                    $query->where('machine_name', 'like', '%' . $exAdminFilter['machine_name'] . '%');
                }
                if (!empty($exAdminFilter['machine_uuid'])) {
                    $query->where('machine_uuid', 'like', '%' . $exAdminFilter['machine_uuid'] . '%');
                }
                if (!empty($exAdminFilter['uuid'])) {
                    $query->where('uuid', $exAdminFilter['uuid']);
                }
                if (!empty($exAdminFilter['search_type'])) {
                    $query->where('is_test', $exAdminFilter['search_type']);
                }
                if (!empty($exAdminFilter['search_is_promoter'])) {
                    $query->where('is_promoter', $exAdminFilter['search_is_promoter']);
                }
                // 玩家姓名筛选
                if (!empty($exAdminFilter['player']['name'])) {
                    $query->whereHas('player', function ($q) use ($exAdminFilter) {
                        $q->where('name', 'like', '%' . $exAdminFilter['player']['name'] . '%');
                    });
                }
                // 玩家UUID筛选
                if (!empty($exAdminFilter['player']['uuid'])) {
                    $query->whereHas('player', function ($q) use ($exAdminFilter) {
                        $q->where('uuid', $exAdminFilter['player']['uuid']);
                    });
                }
                // 游戏分类筛选
                if (!empty($exAdminFilter['cate_id'])) {
                    $cate_id = $exAdminFilter['cate_id'];
                    $query->whereHas('machine', function ($q) use ($cate_id) {
                        $q->whereIn('cate_id', $cate_id);
                    });
                }
                // 日期类型筛选
                if (isset($exAdminFilter['date_type'])) {
                    $query->where(getDateWhere($exAdminFilter['date_type'], 'created_at'));
                }

                // 统计数据（应用所有筛选条件）
                $totalData = $query->selectRaw('
                    SUM(IF(status = ' . PlayerLotteryRecord::STATUS_UNREVIEWED . ', amount, 0)) as total_unreviewed_amount,
                    SUM(IF(status = ' . PlayerLotteryRecord::STATUS_REJECT . ', amount, 0)) as total_reject_amount,
                    SUM(IF(status = ' . PlayerLotteryRecord::STATUS_PASS . ', amount, 0)) as total_pass_amount,
                    SUM(IF(status = ' . PlayerLotteryRecord::STATUS_COMPLETE . ', amount, 0)) as total_complete_amount,
                    COUNT(*) as total_count
                ')->first();

                // 按游戏类型分组统计（保留权限过滤和时间范围等筛选）
                $jpQuery = clone $baseQuery;
                // 应用筛选条件（排除 status，由下面统一分配）
                if (!empty($exAdminFilter['created_at_start'])) {
                    $jpQuery->where('created_at', '>=', $exAdminFilter['created_at_start']);
                }
                if (!empty($exAdminFilter['created_at_end'])) {
                    $jpQuery->where('created_at', '<=', $exAdminFilter['created_at_end']);
                }
                if (isset($exAdminFilter['date_type'])) {
                    $jpQuery->where(getDateWhere($exAdminFilter['date_type'], 'created_at'));
                }
                if (!empty($exAdminFilter['search_type'])) {
                    $jpQuery->where('is_test', $exAdminFilter['search_type']);
                }

                // 状态筛选：跟随用户选择，未选择时默认只看已完成
                if (!empty($exAdminFilter['status'])) {
                    $jpQuery->where('status', $exAdminFilter['status']);
                } else {
                    $jpQuery->where('status', PlayerLotteryRecord::STATUS_COMPLETE);
                }

                $jpTotalData = $jpQuery->selectRaw('IFNULL(SUM(amount), 0) as total_amount, game_type, lottery_id, lottery_name, lottery_type, lottery_sort')
                    ->groupBy('game_type', 'lottery_id', 'lottery_name', 'lottery_type', 'lottery_sort')
                    ->orderBy('lottery_type')
                    ->orderBy('lottery_sort')
                    ->get();

                $data = [
                    [
                        'title' => admin_trans('player_lottery_record.total_data.total_complete_amount'),
                        'number' => !empty($totalData['total_complete_amount']) ? floatval($totalData['total_complete_amount']) : 0,
                        'prefix' => '',
                        'suffix' => ''
                    ],
                    [
                        'title' => admin_trans('player_lottery_record.total_data.total_pass_amount'),
                        'number' => !empty($totalData['total_pass_amount']) ? floatval($totalData['total_pass_amount']) : 0,
                        'prefix' => '',
                        'suffix' => ''
                    ],
                    [
                        'title' => admin_trans('player_lottery_record.total_data.total_unreviewed_amount'),
                        'number' => !empty($totalData['total_unreviewed_amount']) ? floatval($totalData['total_unreviewed_amount']) : 0,
                        'prefix' => '',
                        'suffix' => ''
                    ],
                    [
                        'title' => admin_trans('player_lottery_record.total_data.total_reject_amount'),
                        'number' => !empty($totalData['total_reject_amount']) ? floatval($totalData['total_reject_amount']) : 0,
                        'prefix' => '',
                        'suffix' => ''
                    ],
                    [
                        'title' => admin_trans('player_lottery_record.total_data.total_count'),
                        'number' => !empty($totalData['total_count']) ? intval($totalData['total_count']) : 0,
                        'prefix' => '',
                        'suffix' => ''
                    ],
                ];

                // 添加游戏类型分组统计
                foreach ($jpTotalData as $value) {
                    // 老虎机类型
                    if ($value->game_type == GameType::TYPE_SLOT) {
                        $data[] = [
                            'title' => $value->lottery_name,
                            'number' => floatval($value->total_amount),
                            'prefix' => admin_trans('game_type.game_type.' . GameType::TYPE_SLOT) . ' - ',
                            'suffix' => ''
                        ];
                    }
                    // 钢珠机类型
                    elseif ($value->game_type == GameType::TYPE_STEEL_BALL) {
                        $data[] = [
                            'title' => $value->lottery_name,
                            'number' => floatval($value->total_amount),
                            'prefix' => admin_trans('game_type.game_type.' . GameType::TYPE_STEEL_BALL) . ' - ',
                            'suffix' => ''
                        ];
                    }
                }

                break;

            case 'StorePlayer':
                // 店家后台设备统计
                /** @var \addons\webman\model\AdminUser $currentAdmin */
                $currentAdmin = Admin::user();
                $storeAdminId = $currentAdmin->id;

                // ✅ 内存优化：定义筛选条件闭包，避免代码重复
                $applyPlayerFilters = function ($query) use ($storeAdminId, $exAdminFilter) {
                    $query->where('store_admin_id', $storeAdminId)
                        ->where('is_promoter', 0);

                    if (!empty($exAdminFilter['player_id'])) {
                        $query->where('id', $exAdminFilter['player_id']);
                    }
                    if (!empty($exAdminFilter['status'])) {
                        $query->where('status', $exAdminFilter['status']);
                    }
                    if (!empty($exAdminFilter['is_crashed'])) {
                        $query->where('is_crashed', $exAdminFilter['is_crashed']);
                    }
                    if (!empty($exAdminFilter['phone'])) {
                        $query->where('phone', 'like', '%' . $exAdminFilter['phone'] . '%');
                    }
                    if (!empty($exAdminFilter['name'])) {
                        $query->where('name', 'like', '%' . $exAdminFilter['name'] . '%');
                    }
                    // 玩家名稱搜尋同時比對暱稱與真實姓名（統計卡須與列表手動同步）
                    if (!empty($exAdminFilter['search_name'])) {
                        $nameKeyword = '%' . $exAdminFilter['search_name'] . '%';
                        $query->where(function ($sub) use ($nameKeyword) {
                            $sub->where('name', 'like', $nameKeyword)
                                ->orWhere('real_name', 'like', $nameKeyword);
                        });
                    }
                    if (!empty($exAdminFilter['created_at_start'])) {
                        $query->where('created_at', '>=', $exAdminFilter['created_at_start']);
                    }
                    if (!empty($exAdminFilter['created_at_end'])) {
                        $query->where('created_at', '<=', $exAdminFilter['created_at_end']);
                    }
                };

                // 检查是否有符合条件的设备
                $hasPlayers = Player::query()->where($applyPlayerFilters)->exists();

                if (!$hasPlayers) {
                    $data = [
                        [
                            'title' => admin_trans('player.total_recharge_amount'),
                            'number' => 0,
                            'prefix' => '',
                            'suffix' => ''
                        ],
                        [
                            'title' => admin_trans('player.total_machine_put_point'),
                            'number' => 0,
                            'prefix' => '',
                            'suffix' => ''
                        ],
                        [
                            'title' => admin_trans('player.total_withdraw_amount'),
                            'number' => 0,
                            'prefix' => '',
                            'suffix' => ''
                        ],
                        [
                            'title' => admin_trans('player.total_lottery_amount'),
                            'number' => 0,
                            'prefix' => '',
                            'suffix' => ''
                        ],
                        [
                            'title' => admin_trans('player.subtotal'),
                            'number' => 0,
                            'prefix' => '',
                            'suffix' => ''
                        ],
                    ];
                    break;
                }

                // ✅ 使用 whereExists 子查询，复用筛选条件
                $deliveryQuery = PlayerDeliveryRecord::query()
                    ->whereExists(function ($query) use ($applyPlayerFilters) {
                        $query->selectRaw(1)
                            ->from('player')
                            ->whereColumn('player.id', 'player_delivery_record.player_id')
                            ->where($applyPlayerFilters);
                    });

                // 应用统计时间范围筛选
                if (!empty($exAdminFilter['stats_start_time'])) {
                    $deliveryQuery->where('created_at', '>=', $exAdminFilter['stats_start_time']);
                }
                if (!empty($exAdminFilter['stats_end_time'])) {
                    $deliveryQuery->where('created_at', '<=', $exAdminFilter['stats_end_time']);
                }

                // 统计财务数据
                $deliveryStats = $deliveryQuery->selectRaw("
                    SUM(CASE WHEN `type` = " . PlayerDeliveryRecord::TYPE_MACHINE . " THEN `amount` ELSE 0 END) AS machine_put_point,
                    SUM(CASE WHEN `type` = " . PlayerDeliveryRecord::TYPE_RECHARGE . " THEN `amount` ELSE 0 END) AS recharge_amount,
                    SUM(CASE WHEN `type` = " . PlayerDeliveryRecord::TYPE_WITHDRAWAL . " AND `withdraw_status` = " . PlayerWithdrawRecord::STATUS_SUCCESS . " THEN `amount` ELSE 0 END) AS withdraw_amount
                ")->first();

                // ✅ 使用 whereExists 子查询，复用筛选条件
                $lotteryQuery = PlayerLotteryRecord::query()
                    ->whereExists(function ($query) use ($applyPlayerFilters) {
                        $query->selectRaw(1)
                            ->from('player')
                            ->whereColumn('player.id', 'player_lottery_record.player_id')
                            ->where($applyPlayerFilters);
                    })
                    ->where('status', PlayerLotteryRecord::STATUS_COMPLETE);

                // 应用统计时间范围筛选
                if (!empty($exAdminFilter['stats_start_time'])) {
                    $lotteryQuery->where('created_at', '>=', $exAdminFilter['stats_start_time']);
                }
                if (!empty($exAdminFilter['stats_end_time'])) {
                    $lotteryQuery->where('created_at', '<=', $exAdminFilter['stats_end_time']);
                }

                // 统计彩金数据
                $lotteryAmount = $lotteryQuery->sum('amount') ?? 0;

                // 计算小计 = (开分 + 投钞) - (洗分 + 彩金)
                $rechargeAmount = floatval($deliveryStats->recharge_amount ?? 0);
                $machinePutPoint = floatval($deliveryStats->machine_put_point ?? 0);
                $withdrawAmount = floatval($deliveryStats->withdraw_amount ?? 0);
                $lotteryAmountFloat = floatval($lotteryAmount);

                // 收入 = 开分 + 投钞
                $incomeTotal = bcadd($rechargeAmount, $machinePutPoint, 2);
                // 支出 = 洗分 + 彩金
                $outcomeTotal = bcadd($withdrawAmount, $lotteryAmountFloat, 2);
                // 小计 = 收入 - 支出
                $subtotal = bcsub($incomeTotal, $outcomeTotal, 2);

                $data = [
                    [
                        'title' => admin_trans('player.total_recharge_amount'),
                        'number' => $rechargeAmount,
                        'prefix' => '',
                        'suffix' => ''
                    ],
                    [
                        'title' => admin_trans('player.total_machine_put_point'),
                        'number' => floatval($deliveryStats->machine_put_point ?? 0),
                        'prefix' => '',
                        'suffix' => ''
                    ],
                    [
                        'title' => admin_trans('player.total_withdraw_amount'),
                        'number' => $withdrawAmount,
                        'prefix' => '',
                        'suffix' => ''
                    ],
                    [
                        'title' => admin_trans('player.total_lottery_amount'),
                        'number' => floatval($lotteryAmount),
                        'prefix' => '',
                        'suffix' => ''
                    ],
                    [
                        'title' => admin_trans('player.subtotal'),
                        'number' => floatval($subtotal),
                        'prefix' => '',
                        'suffix' => ''
                    ],
                ];

                break;

            case 'PlayerLotteryRecord':
            case 'ChannelPlayerLotteryRecord':
                // 创建基础查询（只包含权限过滤）
                $baseQuery = PlayerLotteryRecord::query();

                // 只有店家后台需要数据权限过滤
                if ($type === 'ChannelPlayerLotteryRecord') {
                    // 获取当前用户信息（用于店家权限过滤）
                    $currentPlayerId = Admin::user()->player_id ?? 0;
                    $currentPlayer = Player::query()->find($currentPlayerId);

                    // 数据权限过滤：根据店家类型过滤玩家
                    if (!empty($currentPlayer)) {
                        if ($currentPlayer->type == Player::PLAYER_TYPE_STORE_MACHINE) {
                            // 店家：只显示其直接推荐的玩家的彩金记录
                            $baseQuery->whereExists(function($q) use ($currentPlayerId) {
                                $q->selectRaw(1)
                                    ->from('player')
                                    ->whereColumn('player.id', 'player_lottery_record.player_id')
                                    ->where('player.recommend_id', $currentPlayerId);
                            });
                        } elseif ($currentPlayer->type == Player::PLAYER_TYPE_AGENT) {
                            // 代理：显示其下级店家推荐的所有玩家的彩金记录
                            $baseQuery->whereExists(function($q) use ($currentPlayerId) {
                                $q->selectRaw(1)
                                    ->from('player as p1')
                                    ->join('player as p2', 'p1.id', '=', 'p2.recommend_id')
                                    ->whereColumn('p2.id', 'player_lottery_record.player_id')
                                    ->where('p1.type', Player::PLAYER_TYPE_STORE_MACHINE)
                                    ->where('p1.recommend_id', $currentPlayerId);
                            });
                        } else {
                            // 其他类型不显示数据
                            $baseQuery->where('player_id', 0);
                        }
                    }
                }

                // 克隆基础查询用于基础统计（会应用所有筛选条件）
                $query = clone $baseQuery;

                // 应用筛选条件（与 PlayerLotteryRecordController/index 保持一致）
                if (!empty($exAdminFilter['created_at_start'])) {
                    $query->where('created_at', '>=', $exAdminFilter['created_at_start']);
                }
                if (!empty($exAdminFilter['created_at_end'])) {
                    $query->where('created_at', '<=', $exAdminFilter['created_at_end']);
                }
                if (!empty($exAdminFilter['amount'])) {
                    $query->where('amount', $exAdminFilter['amount']);
                }
                if (!empty($exAdminFilter['lottery_name'])) {
                    $query->where('lottery_name', 'like', '%' . $exAdminFilter['lottery_name'] . '%');
                }
                if (!empty($exAdminFilter['lottery_type'])) {
                    $query->where('lottery_type', $exAdminFilter['lottery_type']);
                }
                if (!empty($exAdminFilter['machine_code'])) {
                    $query->where('machine_code', 'like', '%' . $exAdminFilter['machine_code'] . '%');
                }
                if (!empty($exAdminFilter['machine_name'])) {
                    $query->where('machine_name', 'like', '%' . $exAdminFilter['machine_name'] . '%');
                }
                if (!empty($exAdminFilter['player_phone'])) {
                    $query->where('player_phone', 'like', '%' . $exAdminFilter['player_phone'] . '%');
                }
                if (!empty($exAdminFilter['status'])) {
                    $query->where('status', $exAdminFilter['status']);
                }
                if (!empty($exAdminFilter['uuid'])) {
                    $query->where('uuid', $exAdminFilter['uuid']);
                }
                if (!empty($exAdminFilter['search_type'])) {
                    $query->where('is_test', $exAdminFilter['search_type']);
                }
                if (!empty($exAdminFilter['search_is_promoter'])) {
                    $query->where('is_promoter', $exAdminFilter['search_is_promoter']);
                }
                if (!empty($exAdminFilter['cate_id'])) {
                    $cate_id = $exAdminFilter['cate_id'];
                    $query->whereHas('machine', function ($q) use ($cate_id) {
                        $q->whereIn('cate_id', $cate_id);
                    });
                }
                if (isset($exAdminFilter['date_type'])) {
                    $query->where(getDateWhere($exAdminFilter['date_type'], 'created_at'));
                }
                if (!empty($exAdminFilter['department_id'])) {
                    $query->where('department_id', $exAdminFilter['department_id']);
                }
                // 所属门店筛选
                if (!empty($exAdminFilter['player']['store_admin_id'])) {
                    $query->whereHas('player', function ($q) use ($exAdminFilter) {
                        $q->where('store_admin_id', $exAdminFilter['player']['store_admin_id']);
                    });
                }

                // 统计数据（应用所有筛选条件）
                $totalData = $query->selectRaw('
                    SUM(IF(status = ' . PlayerLotteryRecord::STATUS_UNREVIEWED . ', amount, 0)) as total_unreviewed_amount,
                    SUM(IF(status = ' . PlayerLotteryRecord::STATUS_REJECT . ', amount, 0)) as total_reject_amount,
                    SUM(IF(status = ' . PlayerLotteryRecord::STATUS_PASS . ', amount, 0)) as total_pass_amount,
                    SUM(IF(status = ' . PlayerLotteryRecord::STATUS_COMPLETE . ', amount, 0)) as total_complete_amount,
                    COUNT(*) as total_count
                ')->first();

                // 按游戏类型分组统计（保留权限过滤和时间范围等筛选）
                $jpQuery = clone $baseQuery;
                // 应用与主查询一致的筛选条件（排除 status 和 lottery_type，因为分组统计固定只看已完成状态）
                if (!empty($exAdminFilter['created_at_start'])) {
                    $jpQuery->where('created_at', '>=', $exAdminFilter['created_at_start']);
                }
                if (!empty($exAdminFilter['created_at_end'])) {
                    $jpQuery->where('created_at', '<=', $exAdminFilter['created_at_end']);
                }
                if (!empty($exAdminFilter['amount'])) {
                    $jpQuery->where('amount', $exAdminFilter['amount']);
                }
                if (!empty($exAdminFilter['lottery_name'])) {
                    $jpQuery->where('lottery_name', 'like', '%' . $exAdminFilter['lottery_name'] . '%');
                }
                if (!empty($exAdminFilter['machine_code'])) {
                    $jpQuery->where('machine_code', 'like', '%' . $exAdminFilter['machine_code'] . '%');
                }
                if (!empty($exAdminFilter['machine_name'])) {
                    $jpQuery->where('machine_name', 'like', '%' . $exAdminFilter['machine_name'] . '%');
                }
                if (!empty($exAdminFilter['player_phone'])) {
                    $jpQuery->where('player_phone', 'like', '%' . $exAdminFilter['player_phone'] . '%');
                }
                if (!empty($exAdminFilter['uuid'])) {
                    $jpQuery->where('uuid', $exAdminFilter['uuid']);
                }
                if (!empty($exAdminFilter['search_type'])) {
                    $jpQuery->where('is_test', $exAdminFilter['search_type']);
                }
                if (!empty($exAdminFilter['search_is_promoter'])) {
                    $jpQuery->where('is_promoter', $exAdminFilter['search_is_promoter']);
                }
                if (!empty($exAdminFilter['cate_id'])) {
                    $cate_id = $exAdminFilter['cate_id'];
                    $jpQuery->whereHas('machine', function ($q) use ($cate_id) {
                        $q->whereIn('cate_id', $cate_id);
                    });
                }
                if (isset($exAdminFilter['date_type'])) {
                    $jpQuery->where(getDateWhere($exAdminFilter['date_type'], 'created_at'));
                }
                if (!empty($exAdminFilter['department_id'])) {
                    $jpQuery->where('department_id', $exAdminFilter['department_id']);
                }
                // 所属门店筛选
                if (!empty($exAdminFilter['player']['store_admin_id'])) {
                    $jpQuery->whereHas('player', function ($q) use ($exAdminFilter) {
                        $q->where('store_admin_id', $exAdminFilter['player']['store_admin_id']);
                    });
                }

                // 状态筛选：跟随用户选择，未选择时默认只看已完成
                if (!empty($exAdminFilter['status'])) {
                    $jpQuery->where('status', $exAdminFilter['status']);
                } else {
                    $jpQuery->where('status', PlayerLotteryRecord::STATUS_COMPLETE);
                }

                $jpTotalData = $jpQuery->selectRaw('IFNULL(SUM(amount), 0) as total_amount, game_type, lottery_id, lottery_name, lottery_type, lottery_sort')
                    ->groupBy('game_type', 'lottery_id', 'lottery_name', 'lottery_type', 'lottery_sort')
                    ->orderBy('lottery_type')
                    ->orderBy('lottery_sort')
                    ->get();

                $data = [
                    [
                        'title' => admin_trans('player_lottery_record.total_data.total_complete_amount'),
                        'number' => !empty($totalData['total_complete_amount']) ? floatval($totalData['total_complete_amount']) : 0,
                        'prefix' => '',
                        'suffix' => ''
                    ],
                    [
                        'title' => admin_trans('player_lottery_record.total_data.total_pass_amount'),
                        'number' => !empty($totalData['total_pass_amount']) ? floatval($totalData['total_pass_amount']) : 0,
                        'prefix' => '',
                        'suffix' => ''
                    ],
                    [
                        'title' => admin_trans('player_lottery_record.total_data.total_unreviewed_amount'),
                        'number' => !empty($totalData['total_unreviewed_amount']) ? floatval($totalData['total_unreviewed_amount']) : 0,
                        'prefix' => '',
                        'suffix' => ''
                    ],
                    [
                        'title' => admin_trans('player_lottery_record.total_data.total_reject_amount'),
                        'number' => !empty($totalData['total_reject_amount']) ? floatval($totalData['total_reject_amount']) : 0,
                        'prefix' => '',
                        'suffix' => ''
                    ],
                    [
                        'title' => admin_trans('player_lottery_record.total_data.total_count'),
                        'number' => !empty($totalData['total_count']) ? intval($totalData['total_count']) : 0,
                        'prefix' => '',
                        'suffix' => ''
                    ],
                ];

                // 添加游戏类型分组统计
                foreach ($jpTotalData as $value) {
                    // 老虎机类型
                    if ($value->game_type == GameType::TYPE_SLOT) {
                        $data[] = [
                            'title' => $value->lottery_name,
                            'number' => floatval($value->total_amount),
                            'prefix' => admin_trans('game_type.game_type.' . GameType::TYPE_SLOT) . ' - ',
                            'suffix' => ''
                        ];
                    }
                    // 钢珠机类型
                    elseif ($value->game_type == GameType::TYPE_STEEL_BALL) {
                        $data[] = [
                            'title' => $value->lottery_name,
                            'number' => floatval($value->total_amount),
                            'prefix' => admin_trans('game_type.game_type.' . GameType::TYPE_STEEL_BALL) . ' - ',
                            'suffix' => ''
                        ];
                    }
                }

                break;

            case 'LotteryTicketRecord':
                // 摸奖券中奖记录统计
                $query = LotteryTicketRecord::query();

                if (!empty($departmentId)) {
                    $query->where('department_id', $departmentId);
                }

                // 应用筛选条件
                if (!empty($exAdminFilter)) {
                    // 活动筛选
                    if (!empty($exAdminFilter['activity_id'])) {
                        $query->where('activity_id', $exAdminFilter['activity_id']);
                    }

                    // 券号筛选
                    if (!empty($exAdminFilter['ticket_no'])) {
                        $query->where('ticket_no', 'like', '%' . $exAdminFilter['ticket_no'] . '%');
                    }

                    // 奖品类型筛选
                    if (!empty($exAdminFilter['prize_type'])) {
                        $query->where('prize_type', $exAdminFilter['prize_type']);
                    }

                    // 发放状态筛选
                    if (isset($exAdminFilter['status']) && $exAdminFilter['status'] !== '') {
                        $query->where('status', $exAdminFilter['status']);
                    }

                    // 玩家相关筛选
                    if (!empty($exAdminFilter['player'])) {
                        $query->whereHas('player', function ($q) use ($exAdminFilter) {
                            if (!empty($exAdminFilter['player']['name'])) {
                                $q->where('name', 'like', '%' . $exAdminFilter['player']['name'] . '%');
                            }
                            if (!empty($exAdminFilter['player']['uuid'])) {
                                $q->where('uuid', 'like', '%' . $exAdminFilter['player']['uuid'] . '%');
                            }
                            if (!empty($exAdminFilter['player']['phone'])) {
                                $q->where('phone', 'like', '%' . $exAdminFilter['player']['phone'] . '%');
                            }
                        });
                    }

                    // 创建时间范围筛选
                    if (!empty($exAdminFilter['created_at'])) {
                        if (!empty($exAdminFilter['created_at'][0])) {
                            $query->where('created_at', '>=', $exAdminFilter['created_at'][0] . ' 00:00:00');
                        }
                        if (!empty($exAdminFilter['created_at'][1])) {
                            $query->where('created_at', '<=', $exAdminFilter['created_at'][1] . ' 23:59:59');
                        }
                    }
                }

                // 待发放统计
                $pendingQuery = clone $query;
                $pendingData = $pendingQuery->where('status', LotteryTicketRecord::STATUS_PENDING)
                    ->selectRaw('COUNT(*) as count, COALESCE(SUM(prize_amount), 0) as amount')
                    ->first();

                // 已发放统计
                $claimedQuery = clone $query;
                $claimedData = $claimedQuery->where('status', LotteryTicketRecord::STATUS_CLAIMED)
                    ->selectRaw('COUNT(*) as count, COALESCE(SUM(prize_amount), 0) as amount')
                    ->first();

                $data = [
                    [
                        'title' => admin_trans('lottery_ticket.stats.pending_count'),
                        'number' => $pendingData->count ?? 0,
                        'prefix' => '',
                        'suffix' => admin_trans('lottery_ticket.stats.count_suffix')
                    ],
                    [
                        'title' => admin_trans('lottery_ticket.stats.pending_amount'),
                        'number' => floatval($pendingData->amount ?? 0),
                        'prefix' => 'NT$',
                        'suffix' => ''
                    ],
                    [
                        'title' => admin_trans('lottery_ticket.stats.claimed_count'),
                        'number' => $claimedData->count ?? 0,
                        'prefix' => '',
                        'suffix' => admin_trans('lottery_ticket.stats.count_suffix')
                    ],
                    [
                        'title' => admin_trans('lottery_ticket.stats.claimed_amount'),
                        'number' => floatval($claimedData->amount ?? 0),
                        'prefix' => 'NT$',
                        'suffix' => ''
                    ],
                ];
                break;

            case 'StoreTicketRedeem':
                $query = TicketRecord::query()
                    ->where('store_admin_id', $adminUserId)
                    ->where('ticket_type', TicketRecord::TYPE_WITHDRAW)
                    ->where('status', '!=', TicketRecord::STATUS_DISABLED);

                if (!empty($exAdminFilter['created_at'][0])) {
                    $query->where('created_at', '>=', $exAdminFilter['created_at'][0]);
                }
                if (!empty($exAdminFilter['created_at'][1])) {
                    $query->where('created_at', '<=', $exAdminFilter['created_at'][1]);
                }
                if (!empty($exAdminFilter['scanned_at'][0])) {
                    $query->where('scanned_at', '>=', $exAdminFilter['scanned_at'][0]);
                }
                if (!empty($exAdminFilter['scanned_at'][1])) {
                    $query->where('scanned_at', '<=', $exAdminFilter['scanned_at'][1]);
                }
                if (isset($exAdminFilter['status']) && $exAdminFilter['status'] !== '') {
                    $query->where('status', $exAdminFilter['status']);
                }
                if (isset($exAdminFilter['source_type_custom'])) {
                    $sourceType = $exAdminFilter['source_type_custom'];
                    if ($sourceType === 'null' || $sourceType === 'NULL') {
                        $query->where(function ($q) {
                            $q->whereNull('source_type')->orWhere('source_type', '');
                        });
                    } elseif ($sourceType !== '') {
                        $query->where('source_type', $sourceType);
                    }
                }
                if (!empty($exAdminFilter['order_id'])) {
                    $query->where('order_id', 'like', '%' . $exAdminFilter['order_id'] . '%');
                }
                if (!empty($exAdminFilter['machine_no'])) {
                    $query->where('machine_no', 'like', '%' . $exAdminFilter['machine_no'] . '%');
                }
                if (!empty($exAdminFilter['store_name'])) {
                    $query->where('store_name', $exAdminFilter['store_name']);
                }
                if (!empty($exAdminFilter['player']['name'])) {
                    $query->whereHas('player', function ($q) use ($exAdminFilter) {
                        $q->where('name', 'like', '%' . $exAdminFilter['player']['name'] . '%');
                    });
                }
                if (!empty($exAdminFilter['player']['uuid'])) {
                    $query->whereHas('player', function ($q) use ($exAdminFilter) {
                        $q->where('uuid', 'like', '%' . $exAdminFilter['player']['uuid'] . '%');
                    });
                }

                $bkUsed = TicketRecord::STATUS_BACKEND_USED;
                $mcUsed = TicketRecord::STATUS_MACHINE_USED;
                $usedIn = "{$bkUsed},{$mcUsed}";
                $totalData = (clone $query)->selectRaw(
                    "sum(score) as total_score,
                     count(*) as total_count,
                     sum(IF(status IN ({$usedIn}), 1, 0)) as used_count,
                     sum(IF(status = {$bkUsed}, score, 0)) as backend_used_score,
                     sum(IF(status = {$mcUsed}, score, 0)) as machine_used_score"
                )->first();

                // 當前班次（從上次交班時間起，不受篩選條件影響）
                // 略過 DataPermissions(department_id) 避免誤篩，store_admin_id 已足夠限定範圍
                $lastShiftRecord = StoreAgentShiftHandoverRecord::query()
                    ->withoutGlobalScope('dataAuth')
                    ->where('bind_admin_user_id', $adminUserId)
                    ->orderBy('id', 'desc')
                    ->first();
                $lastShiftTime = $lastShiftRecord?->end_time;

                $shiftQuery = TicketRecord::query()
                    ->withoutGlobalScope('dataAuth')
                    ->where('store_admin_id', $adminUserId)
                    ->where('ticket_type', TicketRecord::TYPE_WITHDRAW)
                    ->where('status', '!=', TicketRecord::STATUS_DISABLED);
                if ($lastShiftTime) {
                    $shiftQuery->where('scanned_at', '>', $lastShiftTime);
                }
                $shiftData = $shiftQuery->selectRaw(
                    "sum(score) as total_score,
                     count(*) as total_count,
                     sum(IF(status IN ({$usedIn}), 1, 0)) as used_count,
                     sum(IF(status = {$bkUsed}, score, 0)) as backend_used_score,
                     sum(IF(status = {$mcUsed}, score, 0)) as machine_used_score"
                )->first();

                $shiftLabel = admin_trans('ticket_machine.redeem.current_shift')
                    . ($lastShiftTime ? ' (' . $lastShiftTime . ')' : '');

                $data = [
                    ['title' => admin_trans('ticket_machine.redeem.total_score'),        'number' => floatval($totalData['total_score'] ?? 0),        'prefix' => '', 'suffix' => ''],
                    ['title' => admin_trans('ticket_machine.redeem.total_count'),         'number' => intval($totalData['total_count'] ?? 0),           'prefix' => '', 'suffix' => ''],
                    ['title' => admin_trans('ticket_machine.redeem.used_count'),          'number' => intval($totalData['used_count'] ?? 0),            'prefix' => '', 'suffix' => ''],
                    ['title' => admin_trans('ticket_machine.redeem.backend_used_score'),  'number' => floatval($totalData['backend_used_score'] ?? 0),  'prefix' => '', 'suffix' => ''],
                    ['title' => admin_trans('ticket_machine.redeem.machine_used_score'),  'number' => floatval($totalData['machine_used_score'] ?? 0),  'prefix' => '', 'suffix' => ''],
                    ['title' => $shiftLabel . ' ' . admin_trans('ticket_machine.redeem.total_score'),       'number' => floatval($shiftData['total_score'] ?? 0),       'prefix' => '', 'suffix' => ''],
                    ['title' => $shiftLabel . ' ' . admin_trans('ticket_machine.redeem.total_count'),        'number' => intval($shiftData['total_count'] ?? 0),          'prefix' => '', 'suffix' => ''],
                    ['title' => $shiftLabel . ' ' . admin_trans('ticket_machine.redeem.used_count'),         'number' => intval($shiftData['used_count'] ?? 0),           'prefix' => '', 'suffix' => ''],
                    ['title' => $shiftLabel . ' ' . admin_trans('ticket_machine.redeem.backend_used_score'), 'number' => floatval($shiftData['backend_used_score'] ?? 0), 'prefix' => '', 'suffix' => ''],
                    ['title' => $shiftLabel . ' ' . admin_trans('ticket_machine.redeem.machine_used_score'), 'number' => floatval($shiftData['machine_used_score'] ?? 0), 'prefix' => '', 'suffix' => ''],
                ];
                break;

            case 'StoreTicketRecord':
                $query = TicketRecord::query()
                    ->where('store_admin_id', $adminUserId)
                    ->whereIn('ticket_type', [
                        TicketRecord::TYPE_RECHARGE,
                        TicketRecord::TYPE_WITHDRAW,
                        TicketRecord::TYPE_EXPERIENCE,
                        TicketRecord::TYPE_WELFARE,
                    ])
                    ->where('status', '!=', TicketRecord::STATUS_DISABLED);

                // between()->dateTimeRange('created_at') 送出格式為 created_at[0]/created_at[1]
                if (!empty($exAdminFilter['created_at'][0])) {
                    $query->where('created_at', '>=', $exAdminFilter['created_at'][0]);
                }
                if (!empty($exAdminFilter['created_at'][1])) {
                    $query->where('created_at', '<=', $exAdminFilter['created_at'][1]);
                }
                if (!empty($exAdminFilter['scanned_at'][0])) {
                    $query->where('scanned_at', '>=', $exAdminFilter['scanned_at'][0]);
                }
                if (!empty($exAdminFilter['scanned_at'][1])) {
                    $query->where('scanned_at', '<=', $exAdminFilter['scanned_at'][1]);
                }
                if (isset($exAdminFilter['status']) && $exAdminFilter['status'] !== '') {
                    $query->where('status', $exAdminFilter['status']);
                }
                if (isset($exAdminFilter['source_type_custom'])) {
                    $sourceType = $exAdminFilter['source_type_custom'];
                    if ($sourceType === 'null' || $sourceType === 'NULL') {
                        $query->where(function ($q) {
                            $q->whereNull('source_type')->orWhere('source_type', '');
                        });
                    } elseif ($sourceType !== '') {
                        $query->where('source_type', $sourceType);
                    }
                }
                if (isset($exAdminFilter['ticket_type']) && $exAdminFilter['ticket_type'] !== '') {
                    $query->where('ticket_type', $exAdminFilter['ticket_type']);
                }
                if (!empty($exAdminFilter['order_id'])) {
                    $query->where('order_id', 'like', '%' . $exAdminFilter['order_id'] . '%');
                }
                if (!empty($exAdminFilter['machine_no'])) {
                    $query->where('machine_no', 'like', '%' . $exAdminFilter['machine_no'] . '%');
                }
                if (!empty($exAdminFilter['player']['name'])) {
                    $query->whereHas('player', function ($q) use ($exAdminFilter) {
                        $q->where('name', 'like', '%' . $exAdminFilter['player']['name'] . '%');
                    });
                }

                $usedIn = TicketRecord::STATUS_BACKEND_USED . ',' . TicketRecord::STATUS_MACHINE_USED;
                $totalData = (clone $query)->selectRaw(
                    "sum(score) as total_score,
                     count(*) as total_count,
                     sum(IF(status IN ({$usedIn}), 1, 0)) as used_count,
                     sum(IF(status IN ({$usedIn}), score, 0)) as used_score"
                )->first();

                // 當前班次統計（不受篩選條件影響，僅限開分票）
                // 略過 DataPermissions(department_id) 避免誤篩，store_admin_id 已足夠限定範圍
                $lastShiftRecord = StoreAgentShiftHandoverRecord::query()
                    ->withoutGlobalScope('dataAuth')
                    ->where('bind_admin_user_id', $adminUserId)
                    ->orderBy('id', 'desc')
                    ->first();
                $lastShiftTime = $lastShiftRecord?->end_time;

                $shiftQuery = TicketRecord::query()
                    ->withoutGlobalScope('dataAuth')
                    ->where('store_admin_id', $adminUserId)
                    ->whereIn('ticket_type', [
                        TicketRecord::TYPE_RECHARGE,
                        TicketRecord::TYPE_WITHDRAW,
                        TicketRecord::TYPE_EXPERIENCE,
                        TicketRecord::TYPE_WELFARE,
                    ])
                    ->where('status', '!=', TicketRecord::STATUS_DISABLED);
                if ($lastShiftTime) {
                    $shiftQuery->where('created_at', '>', $lastShiftTime);
                }
                $shiftData = $shiftQuery->selectRaw(
                    "sum(score) as total_score,
                     count(*) as total_count,
                     sum(IF(status IN ({$usedIn}), 1, 0)) as used_count,
                     sum(IF(status IN ({$usedIn}), score, 0)) as used_score"
                )->first();

                $shiftLabel = admin_trans('ticket_machine.record.current_shift')
                    . ($lastShiftTime ? ' (' . $lastShiftTime . ')' : '');

                $data = [
                    [
                        'title'  => admin_trans('ticket_machine.record.total_score'),
                        'number' => floatval($totalData['total_score'] ?? 0),
                        'prefix' => '',
                        'suffix' => '',
                    ],
                    [
                        'title'  => admin_trans('ticket_machine.record.total_count'),
                        'number' => intval($totalData['total_count'] ?? 0),
                        'prefix' => '',
                        'suffix' => '',
                    ],
                    [
                        'title'  => admin_trans('ticket_machine.record.used_count'),
                        'number' => intval($totalData['used_count'] ?? 0),
                        'prefix' => '',
                        'suffix' => '',
                    ],
                    [
                        'title'  => admin_trans('ticket_machine.record.used_score'),
                        'number' => floatval($totalData['used_score'] ?? 0),
                        'prefix' => '',
                        'suffix' => '',
                    ],
                    [
                        'title'  => $shiftLabel . ' ' . admin_trans('ticket_machine.record.total_score'),
                        'number' => floatval($shiftData['total_score'] ?? 0),
                        'prefix' => '',
                        'suffix' => '',
                    ],
                    [
                        'title'  => $shiftLabel . ' ' . admin_trans('ticket_machine.record.total_count'),
                        'number' => intval($shiftData['total_count'] ?? 0),
                        'prefix' => '',
                        'suffix' => '',
                    ],
                    [
                        'title'  => $shiftLabel . ' ' . admin_trans('ticket_machine.record.used_count'),
                        'number' => intval($shiftData['used_count'] ?? 0),
                        'prefix' => '',
                        'suffix' => '',
                    ],
                    [
                        'title'  => $shiftLabel . ' ' . admin_trans('ticket_machine.record.used_score'),
                        'number' => floatval($shiftData['used_score'] ?? 0),
                        'prefix' => '',
                        'suffix' => '',
                    ],
                ];
                break;
        }
        return Response::success($data);
    }
}
