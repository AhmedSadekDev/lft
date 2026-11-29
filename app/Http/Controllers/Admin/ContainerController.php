<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ContainerRequest;
use App\Models\Container;
use App\Models\Booking;
use App\Models\BookingContainer;
use Dotenv\Validator;
use Maatwebsite\Excel\Facades\Excel;
use App\Exports\BookingContainerDetails;
use Illuminate\Http\Request;

class ContainerController extends Controller
{

    public function __construct()
    {
        $this->middleware('permission:containers.index')->only('index');
        $this->middleware('permission:containers.create')->only(['create', 'store']);
        $this->middleware('permission:containers.update|containers.udpate')->only(['edit', 'update']);
        $this->middleware('permission:containers.delete')->only('destroy');
    }
    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function index(Request $request)
    {
        $query = Container::query();

        // تطبيق البحث إذا كان موجود
        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function($q) use ($search) {
                $q->where('type', 'like', '%' . $search . '%')
                    ->orWhere('size', 'like', '%' . $search . '%');
            });
        }

        $containers = $query->orderBy('id', 'desc')->paginate(15)->withQueryString();

        return view('admin.containers.index', compact('containers'));
    }

    /**
     * Show the form for creating a new resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function create()
    {
        $input =[
            'method' => 'POST',
            'action' => route('containers.store'),
        ];

        return view('admin.containers.create', $input);
    }

    /**
     * Store a newly created resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response
     */
    public function store(ContainerRequest $request)
    {
        Container::create($request->validated());
        return redirect()->route('containers.index');
    }

    /**
     * Display the specified resource.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function show($id)
    {
        //
    }

    /**
     * Show the form for editing the specified resource.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function edit(Container $container)
    {
        $input = [
            'method'    => 'PUT',
            'action'    => route('containers.update', $container->id),
            'container' => $container,
        ];

        return view('admin.containers.edit', $input);
    }

    /**
     * Update the specified resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function update(Request $request, Container $container)
    {
        $validated = $request->validate([
            'type'          => 'required|max:100',
            'size'          => 'required|max:100',
        ]);

        $container->update($validated);
        return redirect()->route('containers.index')->with('success', __('alerts.updated_successfully'));
    }

    /**
     * Remove the specified resource from storage.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function destroy(Container $container)
    {
        $container->delete();
        return response()->json(['staus' => true, 'msg' => __('alerts.deleted_successfully')], 200);
    }

    public function export(Request $request)
    {
        $bookings = Booking::query()->filterListing($request);

        $currentStage = $request->get('stage', $request->get('status', 'all'));
        if ($currentStage && $currentStage !== 'all') {
            $bookings->filterStage($currentStage);
        }

        // If ids are provided, filter by them (for backward compatibility)
        if ($request->filled('ids')) {
            $bookings->whereIn('id', explode(',', $request->ids));
        }

        $containerIds = BookingContainer::whereIn('booking_id', $bookings->select('bookings.id'))->pluck('id')->all();

        return Excel::download(new BookingContainerDetails($containerIds), 'booking_containers.xlsx');
    }

}
