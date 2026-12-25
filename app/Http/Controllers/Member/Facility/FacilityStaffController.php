<?php

namespace App\Http\Controllers\Member\Facility;

use App\Http\Controllers\Admin\Facility\FacilityStaffController as BaseController;

class FacilityStaffController extends BaseController
{
    protected string $routePrefix = 'member.facility';
    protected string $layout = 'member.layouts.app';
}
