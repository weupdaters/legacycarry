<?php

namespace App\Http\Controllers\Member\Facility;

use App\Http\Controllers\Admin\Facility\ChecklistController as BaseController;

class ChecklistController extends BaseController
{
    protected string $routePrefix = 'member.facility';
    protected string $layout = 'member.layouts.app';
}
