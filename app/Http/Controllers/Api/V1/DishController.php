<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreDishRequest;
use App\Http\Resources\DishResource;
use App\Http\Responses\ApiResponse;
use App\Models\Dish;
use Illuminate\Http\Request;

class DishController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        // // return Dish::all();
        // return Dish::where('price', '<=', 25000)
        //     ->orderBy('price')
        //     ->get();

        // return $fasting = Dish::where('is_fasting', true)->count();
        // return $page = Dish::paginate(15);

        // /dishes/?area=Kazanchis&max_price=2000&fasting=true
        $query = Dish::query();

        // Each filter applies only when the client sent it
        $query->when($request->filled('area'), fn($q) =>
        $q->where('area', $request->query('area')));

        $query->when($request->filled('max_price'), fn($q) =>
        $q->where('price', '<=', (int) $request->query('max_price')));

        $query->when($request->boolean('fasting'), fn($q) =>
        $q->where('is_fasting', true));

        $query->orderBy('price');

        return DishResource::collection(
            $query->get()
        );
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
