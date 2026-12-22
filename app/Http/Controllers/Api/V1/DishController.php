<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Actions\Dishes\CreateDishAction;
use App\Actions\Dishes\UpdateDishAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\IndexDishRequest;
use App\Http\Requests\StoreDishImageRequest;
use App\Http\Requests\StoreDishRequest;
use App\Http\Requests\UpdateDishRequest;
use App\Http\Resources\DishResource;
use App\Http\Responses\ApiResponse;
use App\Mail\OrderConfirmation;
use App\Models\Dish;
use App\Notifications\AddisEats;
use App\Queries\ListDishesQuery;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Image\ImageManager;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

final class DishController extends Controller
{
    public function index(IndexDishRequest $request, ListDishesQuery $query): AnonymousResourceCollection
    {
        return DishResource::collection($query->execute($request));
    }

    public function store(StoreDishRequest $request, CreateDishAction $action): JsonResponse
    {
        Gate::authorize('create', [Dish::class, (int) $request->validated('restaurant_id')]);

        $dish = $action->execute($request->validated());

        return ApiResponse::created(
            new DishResource($dish),
            route('v1.dishes.show', $dish, absolute: false),
        );
    }

    public function show(Dish $dish): DishResource
    {
        return new DishResource($dish->load('restaurant:id,name,phone,area,is_active'));
    }

    public function update(UpdateDishRequest $request, Dish $dish, UpdateDishAction $action): DishResource
    {
        Gate::authorize('update', $dish);

        return new DishResource($action->execute($dish, $request->validated()));
    }

    public function destroy(Dish $dish): Response
    {
        Gate::authorize('delete', $dish);

        $dish->delete();

        return response()->noContent();
    }

    public function image(StoreDishImageRequest $request, Dish $dish)
    {
        $file = $request->file('image');

        if ($request->hasFile('image')) {
            // $file->storeAs('images', $file->getClientOriginalName());
            // $file->storeAs('images', \Illuminate\Support\Str::uuid() . '.' . $file->getClientOriginalExtension());
            $path = $request->file('image')->store('dishes', 'local');
            // $image = ImageManager::gd()->read($file->getRealPath())->scaleDown(width: 1200);
            // Storage::disk('private')->put($path, (string) $image->toJpeg(quality: 82));

            echo $path;

            return [
                'client file name' => $file->getClientOriginalName(),   // "doro.jpg" — the client's claim

                'excetensions' => $file->getClientOriginalExtension(),  // "jpg"   — also a claim
                'mime type' => $file->getClientMimeType(),      // "image/jpeg" — a claim too

                'sniffed mime type' => $file->getMimeType(),             // sniffed from the bytes — a fact
                'derived from sniffed type' => $file->extension(),               // derived from the sniffed type
                'bytes' => $file->getSize(),                 // bytes — a fact
                'path' => $file->getRealPath(),             // /tmp/phpA9f2c1 — where it is now

                'did the upload complete' => $file->isValid(),                 // did the upload complete?
                'request has file' => $request->hasFile('image'),
            ];
        }
    }

    public function check_image()
    {
        return Storage::url('dishes/ABxAnzZiTaJ0rn5ePJjTVs5bNUs3epTXB6HhAGll.png');
        // Storage::disk('local')->put(
        //     'dishes/ABxAnzZiTaJ0rn5ePJjTVs5bNUs3epTXB6HhAGll.png',
        //     "dish-1.png",
        // );
    }

    public function sendMail()
    {
        $to = ['abelteshe@gmail.com', 'tewodorswase2@gmail.com', 'solomonabel369@gmail.com'];
        // dd($to);
        try {
            Mail::to($to)->send(new OrderConfirmation);

            return response()->json(['message' => 'Email sent successfully']);
        } catch (Exception $e) {
            return $e->getMessage();
        }
    }

    public function sendNotification()
    {
        // In a real application, validate the request and save the student first.
        $name = 'Abel Teshome';
        $email = ['abelteshe@gmail.com', 'solomonabel369@gmail.com', 'leoulbirhanu46@gmail.com', 'tewodroswase2@gmail.com'];

        Notification::route('mail', $email)
            ->notify(new AddisEats($name));

        // Notification::send($email, new AddisEats($name));

        return response()->json([
            'message' => 'email sent successfully.',
        ]);
    }
}
