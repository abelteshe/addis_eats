<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreDishRequest;
use App\Http\Resources\DishResource;
use App\Http\Responses\ApiResponse;
use App\Models\Dish;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;

class DishController extends Controller
{
    /**
     * List dishes
     *
     * Returns a paginated list of dishes, newest price first by default.
     * Filters combine: an area filter and a price cap apply together.
     *
     * @group Dishes
     * @queryParam area string Filter to one delivery zone. Example: Bole
     * @queryParam max_price integer Maximum price in santim. Example: 25000
     * @queryParam fasting boolean Only fasting dishes. Example: 1
     * @queryParam sort string Sort column, minus for descending. Example: -price
     * @queryParam per_page integer Page size, maximum 100. Example: 15
     *
     * @response 200 scenario="A page of dishes" {"data":[{"id":3,
     *   "name":"Shiro","price_etb":"180.00","area":"Piassa"}]}
     *
     * @response 401 scenario="Missing credentials" {"error":"Unauthenticated"}
     *
     * @response 422 scenario="Invalid parameters" {"errors":{"area":["The area must be a string."]}}
     *
     * @response 500 scenario="Database error" {"error":"Internal server error"}
     */
    public function index(Request $request)
    {
        $area = $request->query('area');

        // return DB::select(
        //     "SELECT * FROM dishes WHERE area = '$area'"
        // );

        // Bole'; DROP TABLE `restaurants`; Select 1=1'
        // return Dish::where('area', $area)->get();

        return DB::select(
            'SELECT * FROM dishes WHERE area = ? and fdfsdfsd = ?',
            [$request->query('area'), $request->query('area')]
        );


        // SELECT * FROM dishes WHERE area = 'Bole'; DROP TABLE `restaurants`; ' Select 1'

        //     Log::info('order.placed', [
        //         'order_id'  => 11,
        //         'user_id'   => 15255,
        //         'area'      => "Kazanchis",
        //         'total'     => 100,      // santim
        //         'line_count' => 2,
        //     ]);

        //     Log::warning('payment.retry', [
        //         'order_id' => 11,
        //         'attempt'  => 2,
        //         'gateway'  => 'telebirr',
        //     ]);


        //     // A phone number is personal data
        //     Log::info('order', ['phone' => '0911234567']);

        //     // A token is a credential in plain text
        //     Log::debug('auth', $request->headers->all());

        //     // A whole body carries everything at once
        //     Log::info('request', $request->all());

        //     // A password, ever, at any level
        //     Log::debug('login', ['password' => ""]);


        //     // // return Dish::all();
        //     // return Dish::where('price', '<=', 25000)
        //     //     ->orderBy('price')
        //     //     ->get();

        //     // return $fasting = Dish::where('is_fasting', true)->count();
        //     // return $page = Dish::paginate(15);

        //     // /dishes/?area=Kazanchis&max_price=2000&fasting=true
        //     $query = Dish::query();

        //     // Each filter applies only when the client sent it
        //     $query->when($request->filled('area'), fn($q) =>
        //     $q->where('area', $request->query('area')));

        //     $query->when($request->filled('max_price'), fn($q) =>
        //     $q->where('price', '<=', (int) $request->query('max_price')));

        //     $query->when($request->boolean('fasting'), fn($q) =>
        //     $q->where('is_fasting', true));

        //     $query->orderBy('price');
        //     echo Hash::make('test');
        //     return DishResource::collection(
        //         $query->get()
        //     );
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(StoreDishRequest $request)
    {

        // // Only these keys are read — never $request->all()
        // $dish = Dish::create($request->only([
        //     'name',
        //     'restaurant',
        //     'price',
        //     'is_fasting',
        //     'area',
        // ]));

        // $data = $request->validate([
        //     'name'  => ['required', 'string', 'max:120'],
        //     'price' => ['required', 'integer', 'min:1'],
        //     'area' => ['required', 'string', 'max:120'],
        // ]);

        // Never reached if validation fails —
        // Laravel throws and returns 422 for you.
        $dish = Dish::create($request->validated());

        return ApiResponse::created(
            new DishResource($dish),
            route('v1.dishes.show', $dish),
        );


        // return response()
        //     ->json($dish, 201)
        //     ->header('Location', route('dishes.show', $dish));
    }

    /**
     * Display the specified resource.
     */
    public function show(Dish $dish)
    {
        // return Dish::find($dish);
        // return Dish::find(1);
        // return Dish::findOrFail(1);
        return new DishResource($dish);

        // return response()->json([
        //     'message' => 'Dish show successfully',
        //     'data' => $dish,
        // ], 200);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, Dish $dish)
    {
        $dish->update($request->only([
            'name',
            'restaurant',
            'price',
            'is_fasting',
            'area',
        ]));

        return $dish;      // 200 with the updated resource

        return response()->json([
            'message' => 'Dish updated successfully',
            'data' => $dish,
        ], 201);
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Dish $dish)
    {
        $dish->delete();

        return response()->json([
            'message' => 'Dish deleted successfully',
        ], 204);
    }
}
