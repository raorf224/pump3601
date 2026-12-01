<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class ProductController extends Controller
{
    private const PRODUCT_SUB_CATEGORIES = [
        'Petrol Engine Oil',
        'Motor Cycle Oil',
        'Diesel Engine Oil',
        'Diesel Engine Oil SAE 50',
    ];

    // CREATE product
    public function store(Request $request)
    {
        $validated = $request->validate($this->productValidationRules());
        $imageName = null;

        try {
            if ($request->hasFile('image')) {
                $imageName = $this->storeProductImage($request->file('image'));
            }

            DB::table('products')->insert([
                'name' => $validated['name'],
                'category' => $validated['category'],
                'description' => $validated['description'] ?? null,
                'unit' => $validated['unit'],
                'sub_category' => $validated['sub_category'] ?? null,
                'image' => $imageName,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        } catch (\Throwable $exception) {
            $this->deleteProductImage($imageName);
            throw $exception;
        }

        return response()->json(['message' => 'Product created successfully'], 201);
    }

    // GET all products
    public function index()
    {
        $products = DB::select('SELECT * FROM products');

        if (!$products) {
            return response()->json(['message' => 'No products found'], 404);
        }

        return response()->json($products, 200);
    }

    public function getByCategory(Request $request, $category)
    {
        // Validate category input
        if (!in_array($category, ['fuel', 'lubricants'])) {
            return response()->json(['message' => 'Invalid category'], 400);
        }

        $subCategory = $request->query('sub_category');
        if ($subCategory !== null && !is_string($subCategory)) {
            return response()->json([
                'message' => 'The sub_category filter must be a string.',
            ], 422);
        }

        $subCategory = trim($subCategory ?? '');
        if (strlen($subCategory) > 45) {
            return response()->json([
                'message' => 'The sub_category filter may not be greater than 45 characters.',
            ], 422);
        }

        $productsQuery = DB::table('products')->where('category', $category);
        if ($subCategory !== '') {
            $productsQuery->whereRaw('LOWER(sub_category) LIKE ?', ['%' . strtolower($subCategory) . '%']);
        }

        $products = $productsQuery->get()->map(function ($product) {
            $imagePath = trim((string) $product->image);
            if ($imagePath === '') {
                $product->image_url = null;

                return $product;
            }

            if (filter_var($imagePath, FILTER_VALIDATE_URL)) {
                $product->image_url = $imagePath;

                return $product;
            }

            $imagePath = ltrim($imagePath, '/');
            if (!Str::startsWith($imagePath, 'uploads/products/')) {
                $imagePath = 'uploads/products/' . basename($imagePath);
            }
            $product->image_url = asset($imagePath);

            return $product;
        });

        if ($products->isEmpty()) {
            return response()->json(['message' => 'No products found for this category'], 404);
        }

        return response()->json($products->values(), 200);
    }



    // GET single product by id
    public function station_products($id)
    {
        $product = DB::select('SELECT p.*,sp.stock,sp.id as spid,sp.station_id,sp.product_id FROM `station_products` sp join products p on sp.product_id =p.id where sp.station_id =?', [$id]);

        if (!$product) {
            return response()->json(['message' => 'Product not found'], 404);
        }

        return response()->json($product, 200);
    }

    public function show($id)
    {
        $product = DB::select('SELECT * FROM products WHERE id = ?', [$id]);

        if (!$product) {
            return response()->json(['message' => 'Product not found'], 404);
        }

        return response()->json($product[0], 200);
    }

    // UPDATE product
    public function update(Request $request, $id)
    {
        $validated = $request->validate($this->productValidationRules());
        $product = DB::table('products')->where('id', $id)->first(['id', 'image']);

        if (!$product) {
            return response()->json(['message' => 'Product not found or not updated'], 404);
        }

        $updates = [
            'name' => $validated['name'],
            'category' => $validated['category'],
            'description' => $validated['description'] ?? null,
            'unit' => $validated['unit'],
            'updated_at' => now(),
        ];
        if ($request->exists('sub_category')) {
            $updates['sub_category'] = $validated['sub_category'] ?? null;
        }

        $newImageName = null;
        try {
            if ($request->hasFile('image')) {
                $newImageName = $this->storeProductImage($request->file('image'));
                $updates['image'] = $newImageName;
            }

            DB::table('products')->where('id', $id)->update($updates);
        } catch (\Throwable $exception) {
            $this->deleteProductImage($newImageName);
            throw $exception;
        }

        if ($newImageName !== null) {
            $this->deleteProductImage($product->image);
        }

        return response()->json(['message' => 'Product updated successfully'], 200);
    }

    // DELETE product
    public function destroy($id)
    {
        $product = DB::table('products')->where('id', $id)->first(['id', 'image']);
        if (!$product) {
            return response()->json(['message' => 'Product not found'], 404);
        }

        DB::table('products')->where('id', $id)->delete();
        $this->deleteProductImage($product->image);

        return response()->json(['message' => 'Product deleted successfully'], 200);
    }

    private function productValidationRules(): array
    {
        return [
            'name' => ['required', 'string', 'max:100'],
            'category' => ['required', 'in:fuel,lubricants'],
            'description' => ['nullable', 'string', 'max:255'],
            'unit' => ['required', 'string', 'max:20'],
            'sub_category' => ['nullable', 'string', Rule::in(self::PRODUCT_SUB_CATEGORIES)],
            'image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ];
    }

    private function storeProductImage(UploadedFile $image): string
    {
        $directory = public_path('uploads/products');
        File::ensureDirectoryExists($directory);

        $filename = Str::random(20) . '.' . strtolower($image->extension());
        $image->move($directory, $filename);

        return 'uploads/products/' . $filename;
    }

    private function deleteProductImage(?string $filename): void
    {
        if (!$filename) {
            return;
        }

        $path = public_path('uploads/products/' . basename($filename));
        if (File::exists($path)) {
            File::delete($path);
        }
    }
    public function stationproduct(Request $request)
    {

        DB::insert('INSERT INTO `station_products`( `station_id`, `product_id`, `stock`) VALUES (?,?,?)', [$request->station_id, $request->product_id, $request->stock]);
        $inserted_id = getPDO()->lastinsertedId;

    }

public function getStationProduct($id)
{
    $product = DB::select("
        SELECT sp.id as station_product_id, 
               sp.station_id,
               s.name as station_name,
               p.id as product_id,
               p.name as product_name,
               sp.stock,
               pp.price,
               pp.effective_from,
               pp.effective_to
        FROM station_products sp
        JOIN products p ON sp.product_id = p.id
        LEFT JOIN stations s on sp.station_id = s.id
        LEFT JOIN product_prices pp ON pp.station_product_id = sp.id
        WHERE sp.id = ?
        ORDER BY pp.created_at DESC, pp.id DESC  -- ✅ Yahan change kiya
        LIMIT 1
    ", [$id]);

    if (!$product) {
        return response()->json(['message' => 'Station Product not found'], 404);
    }

    return response()->json($product[0], 200);
}


public function updateStationProduct(Request $request, $id)
{
    DB::beginTransaction();
    try {
        $request->validate([
            'price'          => 'required|numeric|min:0',
            'effective_from' => 'required|date',
            'effective_to'   => 'required|date',
            'shift_id'       => 'nullable|integer',
        ]);

        // 1. Latest price row
        $existing = DB::selectOne(
            "SELECT * FROM product_prices 
             WHERE station_product_id = ? 
             ORDER BY created_at DESC, id DESC 
             LIMIT 1",
            [$id]
        );

        if ($existing) {
            // 2. product_prices UPDATE
            DB::update(
                "UPDATE product_prices 
                 SET price = ?, effective_from = ?, effective_to = ?, shift_id = ?, station_id = ?, updated_at = NOW()
                 WHERE id = ?",
                [
                    $request->price,
                    $request->effective_from,
                    $request->effective_to,
                    $request->shift_id ?? null,
                    $request->station_id ?? null,
                    $existing->id
                ]
            );

            // 3. ✅ Log mein nayi entry (updated values)
            DB::insert(
                "INSERT INTO product_prices_log 
                    (product_price_id, price, effective_from, effective_to, created_at)
                 VALUES (?, ?, ?, ?, NOW())",
                [
                    $existing->id,
                    $request->price,
                    $request->effective_from,
                    $request->effective_to,
                ]
            );

        } else {
            // Koi row nahi → insert karo + log
            DB::insert(
                "INSERT INTO product_prices 
                    (station_product_id, price, effective_from, effective_to, shift_id, station_id, created_at, updated_at)
                 VALUES (?, ?, ?, ?, ?, ?, NOW(), NOW())",
                [
                    $id,
                    $request->price,
                    $request->effective_from,
                    $request->effective_to,
                    $request->shift_id ?? null,
                    $request->station_id ?? null,
                ]
            );
            $priceId = DB::getPdo()->lastInsertId();

            DB::insert(
                "INSERT INTO product_prices_log 
                    (product_price_id, price, effective_from, effective_to, created_at)
                 VALUES (?, ?, ?, ?, NOW())",
                [$priceId, $request->price, $request->effective_from, $request->effective_to]
            );
        }

        DB::commit();
        return response()->json(['message' => 'Station Product updated successfully'], 200);

    } catch (\Exception $e) {
        DB::rollBack();
        return response()->json([
            'message' => 'Failed to update Station Product',
            'error'   => $e->getMessage()
        ], 500);
    }
}

public function updateStationProduct1(Request $request, $id)
{
    DB::beginTransaction();
    try {
        // 1. Update stock in station_products
        DB::update("
            UPDATE station_products 
            SET stock = ?, updated_at = NOW() 
            WHERE id = ?
        ", [
            $request->stock,
            $id
        ]);

        // 2. ✅ FIXED: INSERT NEW PRICE RECORD (update nahi)
        DB::insert("
            INSERT INTO product_prices (station_product_id, price, effective_from, effective_to, created_at, updated_at) 
            VALUES (?, ?, ?, ?, NOW(), NOW())
        ", [
            $id,
            $request->price,
            $request->effective_from,
            $request->effective_to, // ✅ ADDED
        ]);

        DB::commit();
        return response()->json(['message' => 'Station Product updated successfully'], 200);

    } catch (\Exception $e) {
        DB::rollBack();
        return response()->json([
            'message' => 'Failed to update Station Product',
            'error' => $e->getMessage()
        ], 500);
    }
}


// ProductController.php main
public function getStationProducts($stationId)
{
    $products = DB::select(
        'SELECT DISTINCT p.*
         FROM products p
         JOIN tanks t ON p.id = t.product_id
         WHERE t.station_id = ? AND t.status = "active"
         ORDER BY p.name',
        [$stationId]
    );

    return response()->json($products);
}


}
