<?php

namespace App\Http\Controllers\Member\Facility;

use App\Http\Controllers\Admin\Facility\AssetController as BaseController;

class AssetController extends BaseController
{
    protected string $routePrefix = 'member.facility';
    protected string $layout = 'member.layouts.app';
}
