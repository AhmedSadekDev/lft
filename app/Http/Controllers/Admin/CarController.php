<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Car\StoreRequest;
use App\Http\Requests\Admin\Car\UpdateRequest;
use App\Models\Car;
use App\Support\FleetSchema;
use Illuminate\Http\Request;

class CarController extends Controller
{

    public function __construct()
    {
        $this->middleware('permission:cars.index')->only('index');
        $this->middleware('permission:cars.create')->only(['create', 'store']);
        $this->middleware('permission:cars.update|cars.udpate')->only(['edit', 'update']);
        $this->middleware('permission:cars.delete')->only('destroy');
    }
    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function index(Request $request)
    {
        $query = Car::with(['deliveryPolicies' => fn ($q) => $q->with(['money_transfer', 'settled_money_transfer', 'extraExpenses', 'payingCars']), 'payingcars']);

        // تطبيق البحث إذا كان موجود
        if ($request->filled('search')) {
            $query->searchListing($request->search);
        }

        $sort = (string) $request->get('sort', 'id');
        $dir = strtolower((string) $request->get('dir', 'desc')) === 'asc' ? 'asc' : 'desc';

        if ($sort === 'last_trip') {
            // ترتيب حسب تاريخ آخر بوليصة/نقلة للسيارة
            $query->orderByRaw(
                '(SELECT MAX(COALESCE(`date`, DATE(`created_at`)))
                  FROM `delivery_policies`
                  WHERE `delivery_policies`.`car_id` = `cars`.`id`) '.$dir
            )->orderBy('id', 'desc');
        } else {
            $query->orderBy('id', $dir);
        }

        $cars = $query->paginate(15)->withQueryString();

        return view('admin.cars.index', compact('cars', 'sort', 'dir'));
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
            'action'    => route('cars.store')
        ];

        return view('admin.cars.create', $input);
    }

    /**
     * Store a newly created resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response
     */
    public function store(StoreRequest $request)
    {
        $car = Car::create($this->carPayload($request->validated()));

        return redirect()->route('cars.index')
            ->with('success', __('alerts.added_successfully'));
    }


    public function edit(Car $car)
    {
        $input = [
            'method'    => 'PUT',
            'action'    => route('cars.update', $car->id),
            'car'   => $car,
        ];

        return view('admin.cars.edit', $input);
    }


    public function update(UpdateRequest $request, Car $car)
    {
        $car->update($this->carPayload($request->validated()));
        return redirect()->route('cars.index')
            ->with('success', __('alerts.updated_successfully'));
    }


    public function destroy(Car $car)
    {
        $car->delete();
        return response()->json(['staus' => true, 'msg' => __('alerts.deleted_successfully')], 200);
    }

    private function carPayload(array $data): array
    {
        if (! FleetSchema::carsReady()) {
            unset($data['ownership'], $data['fleet_name']);

            return $data;
        }

        $data['ownership'] = ($data['ownership'] ?? Car::OWNERSHIP_EXTERNAL) === Car::OWNERSHIP_COMPANY
            ? Car::OWNERSHIP_COMPANY
            : Car::OWNERSHIP_EXTERNAL;
        $data['fleet_name'] = trim((string) ($data['fleet_name'] ?? '')) ?: null;

        return $data;
    }

}
