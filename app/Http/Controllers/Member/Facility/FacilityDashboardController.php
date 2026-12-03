<?php

namespace App\Http\Controllers\Member\Facility;

use App\Http\Controllers\Admin\Facility\FacilityDashboardController as BaseController;

class FacilityDashboardController extends BaseController
{
    protected string $routePrefix = 'member.facility';
    protected string $layout = 'member.layouts.app';
}
