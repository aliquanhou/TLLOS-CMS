<?php

namespace App\Modules\SystemConfig\Controllers;

use App\Core\Setting\KeyValueSettingController;
use Illuminate\Http\Request;

/**
 * 站点设置。
 * 数据源：settings 表 group=web（原 web_settings 表已收编）。
 *
 * 约定：website_ / agreement_ / copyright_ 三组各管一段，互不覆盖。
 */
class WebSettingController extends KeyValueSettingController
{
    protected string $group = 'web';

    public function index(Request $request)
    {
        return $this->success($this->readAll());
    }

    public function save(Request $request)
    {
        return $this->saveOrFail($request);
    }

    public function setWebsite(Request $request)
    {
        return $this->saveOrFail($request, 'website_');
    }

    public function setAgreement(Request $request)
    {
        return $this->saveOrFail($request, 'agreement_');
    }

    public function setCopyright(Request $request)
    {
        return $this->saveOrFail($request, 'copyright_');
    }

    public function getWebsite()
    {
        return $this->success($this->readPrefix('website_'));
    }

    public function getAgreement()
    {
        return $this->success($this->readPrefix('agreement_'));
    }

    public function getCopyright()
    {
        return $this->success($this->readPrefix('copyright_'));
    }
}
