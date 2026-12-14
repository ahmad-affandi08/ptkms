<?php

use App\Admin\AdminServiceProvider;
use App\Domain\Accounting\AccountingServiceProvider;
use App\Domain\FieldService\FieldServiceServiceProvider;
use App\Domain\Help\HelpServiceProvider;
use App\Domain\Hr\HrServiceProvider;
use App\Domain\Inventory\InventoryServiceProvider;
use App\Domain\Mobile\MobileServiceProvider;
use App\Domain\Payroll\PayrollServiceProvider;
use App\Domain\Purchasing\PurchasingServiceProvider;
use App\Domain\Sales\SalesServiceProvider;
use App\Domain\Site\SiteServiceProvider;
use App\Domain\System\SystemServiceProvider;
use App\Providers\AppServiceProvider;

return [
    AppServiceProvider::class,
    AdminServiceProvider::class,
    SiteServiceProvider::class,
    FieldServiceServiceProvider::class,
    SalesServiceProvider::class,
    InventoryServiceProvider::class,
    PurchasingServiceProvider::class,
    AccountingServiceProvider::class,
    HrServiceProvider::class,
    PayrollServiceProvider::class,
    MobileServiceProvider::class,
    HelpServiceProvider::class,
    SystemServiceProvider::class,
];
