<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Driver\StoreRequest;
use App\Http\Requests\Admin\Driver\UpdateRequest;
use App\Models\Driver;
use App\Support\FleetSchema;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Notification;

class DriverController extends Controller
{
    public function __construct()
    {
        $this->middleware('permission:drivers.index')->only('index');
        $this->middleware('permission:drivers.create')->only(['create', 'store']);
        $this->middleware('permission:drivers.update|drivers.udpate')->only(['edit', 'update']);
        $this->middleware('permission:drivers.delete')->only('destroy');
    }
    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function index(Request $request)
    {
        $query = Driver::query();

        // تطبيق البحث إذا كان موجود
        if ($request->filled('search')) {
            $search = $request->search;
            if (Driver::extraPhonesReady()) {
                $query->where(fn ($q) => $q->searchListing($search)->orWhere('extra_phones', 'like', "%{$search}%"));
            } else {
                $query->searchListing($search);
            }
        }

        $drivers = $query->orderBy('id', 'desc')->paginate(15)->withQueryString();

        return view('admin.drivers.index', compact('drivers'));
    }
    /**
     * Show the form for creating a new resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function create()
    {
        $input = [
            'method'    => 'POST',
            'action'    => route('drivers.store')
        ];

        return view('admin.drivers.create', $input);
    }

    /**
     * Store a newly created resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response
     */
    public function store(StoreRequest $request)
    {
        $driver = Driver::create($this->driverPayload($request->validated()));

        return redirect()->route('drivers.index')
            ->with('success', __('alerts.added_successfully'));
    }


    public function edit(Driver $driver)
    {
        $input = [
            'method'    => 'PUT',
            'action'    => route('drivers.update', $driver->id),
            'driver'   => $driver,
        ];

        return view('admin.drivers.edit', $input);
    }


    public function update(UpdateRequest $request, Driver $driver)
    {
        $driver->update($this->driverPayload($request->validated()));
        return redirect()->route('drivers.index')
            ->with('success', __('alerts.updated_successfully'));
    }


    public function destroy(Driver $driver)
    {
        $driver->delete();
        return response()->json(['staus' => true, 'msg' => __('alerts.deleted_successfully')], 200);
    }

    private function driverPayload(array $data): array
    {
        if (Driver::extraPhonesReady()) {
            $extra = array_values(array_map('strval', $data['extra_phones'] ?? []));
            $data['extra_phones'] = $extra ?: null;
        } else {
            unset($data['extra_phones']);
        }

        if (! FleetSchema::driversReady()) {
            unset($data['ownership']);

            return $data;
        }

        $data['ownership'] = ($data['ownership'] ?? Driver::OWNERSHIP_EXTERNAL) === Driver::OWNERSHIP_COMPANY
            ? Driver::OWNERSHIP_COMPANY
            : Driver::OWNERSHIP_EXTERNAL;

        return $data;
    }

}
