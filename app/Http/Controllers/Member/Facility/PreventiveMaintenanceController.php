<?php

namespace App\Http\Controllers\Member\Facility;

use App\Http\Controllers\Admin\Facility\PreventiveMaintenanceController as BaseController;

class PreventiveMaintenanceController extends BaseController
{
    protected string $routePrefix = 'member.facility';
    protected string $layout = 'member.layouts.app';
}
