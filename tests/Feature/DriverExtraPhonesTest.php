<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\DriverController;
use App\Http\Requests\Admin\Driver\StoreRequest;
use App\Http\Requests\Admin\Driver\UpdateRequest;
use App\Models\Driver;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class DriverExtraPhonesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        // Isolated schema: never migrate, truncate, or connect to the project's real database.
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');
        Schema::create('drivers', function (Blueprint $t) {
            $t->id();
            $t->string('name')->nullable();
            $t->string('phone')->nullable();
            $t->text('extra_phones')->nullable();
            $t->string('national_id')->nullable();
            $t->string('passport_number')->nullable();
            $t->timestamps();
        });
    }

    private function request(string $class, array $data, ?Driver $driver = null)
    {
        $request = $class::create('/drivers', 'POST', $data);
        $route = new Route('POST', '/drivers', []);
        $route->bind($request);
        if ($driver) {
            $route->setParameter('driver', $driver);
        }
        $request->setRouteResolver(fn () => $route);
        $request->setContainer($this->app)->setRedirector($this->app['redirect']);
        $request->validateResolved();

        return $request;
    }

    private function store(array $data): Driver
    {
        app(DriverController::class)->store($this->request(StoreRequest::class, $data));

        return Driver::latest('id')->first();
    }

    private function update(Driver $driver, array $data): Driver
    {
        app(DriverController::class)->update($this->request(UpdateRequest::class, $data, $driver), $driver);

        return $driver->fresh();
    }

    private function errors(callable $call): array
    {
        try {
            $call();
        } catch (HttpResponseException $e) {
            return $e->getResponse()->getSession()->get('errors')->getBag('default')->keys();
        }
        $this->fail('Validation should fail.');
    }

    public function test_driver_can_have_several_numbers(): void
    {
        $driver = $this->store(['name' => 'أحمد', 'phone' => '01000000001', 'extra_phones' => ['01000000002', '', '01000000003']]);
        $this->assertSame(['01000000001', '01000000002', '01000000003'], $driver->allPhones());
        $this->assertSame('01000000001 - 01000000002 - 01000000003', $driver->phonesText());

        $driver = $this->update($driver, ['name' => 'أحمد', 'phone' => '01000000001', 'extra_phones' => ['01000000003']]);
        $this->assertSame(['01000000003'], $driver->extraPhones());

        $found = app(DriverController::class)->index(Request::create('/drivers', 'GET', ['search' => '0000003']))->getData()['drivers'];
        $this->assertSame([$driver->id], $found->pluck('id')->all());

        $driver = $this->update($driver, ['name' => 'أحمد', 'phone' => '01000000001']);
        $this->assertSame([], $driver->extraPhones());
        $this->assertNull(DB::table('drivers')->value('extra_phones'));
    }

    public function test_repeated_or_taken_numbers_are_rejected(): void
    {
        $this->store(['name' => 'أحمد', 'phone' => '01000000001', 'extra_phones' => ['01000000002']]);

        $this->assertContains('extra_phones.0', $this->errors(fn () => $this->store(['name' => 'ب', 'phone' => '01000000009', 'extra_phones' => ['01000000009']])));
        $this->assertContains('extra_phones.0', $this->errors(fn () => $this->store(['name' => 'ب', 'phone' => '01000000009', 'extra_phones' => ['01000000001']])));
        $this->assertContains('extra_phones.0', $this->errors(fn () => $this->store(['name' => 'ب', 'phone' => '01000000009', 'extra_phones' => ['01000000002']])));
        $this->assertContains('phone', $this->errors(fn () => $this->store(['name' => 'ب', 'phone' => '01000000002'])));
        $this->assertContains('extra_phones.0', $this->errors(fn () => $this->store(['name' => 'ب', 'phone' => '01000000009', 'extra_phones' => ['123']])));
    }

    public function test_form_lists_saved_extra_numbers(): void
    {
        $driver = $this->store(['name' => 'أحمد', 'phone' => '01000000001', 'extra_phones' => ['01000000002']]);
        view()->share('errors', new \Illuminate\Support\ViewErrorBag);

        $html = view('admin.drivers.form', ['method' => 'PUT', 'action' => '/drivers/'.$driver->id, 'driver' => $driver])->render();

        $this->assertStringContainsString('value="01000000002"', $html);
        $this->assertStringContainsString('driver-extra-phone-add', $html);
    }

    public function test_works_before_the_column_is_added(): void
    {
        Schema::table('drivers', fn (Blueprint $t) => $t->dropColumn('extra_phones'));

        $driver = $this->store(['name' => 'أحمد', 'phone' => '01000000001', 'extra_phones' => ['01000000002']]);
        $this->assertSame(['01000000001'], $driver->allPhones());
    }
}
