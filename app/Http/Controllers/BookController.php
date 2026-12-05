<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreBookRequest;
use App\Http\Requests\UpdateBookRequest;
use App\Models\Book;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class BookController extends Controller
{
    /**
     * List all books ordered from newest to oldest.
     */
    public function index(): JsonResponse
    {
        return response()->json(Book::latest()->get());
    }

    /**
     * Store a newly created book, optionally with a cover image.
     */
    public function store(StoreBookRequest $request): JsonResponse
    {
        $data = $request->safe()->only([
            'judul',
            'penulis',
            'penerbit',
            'tahun_terbit',
            'stok',
        ]);

        if ($request->hasFile('cover')) {
            $data['cover'] = $this->storeCover($request->file('cover'));
        }

        $book = Book::create($data);

        return response()->json($book, 201);
    }

    /**
     * Display the specified book.
     */
    public function show(int|string $id): JsonResponse
    {
        return response()->json($this->findBook($id));
    }

    /**
     * Update the specified book and handle cover replacement or removal.
     */
    public function update(UpdateBookRequest $request, int|string $id): JsonResponse
    {
        $book = $this->findBook($id);
        $data = $request->safe()->only([
            'judul',
            'penulis',
            'penerbit',
            'tahun_terbit',
            'stok',
        ]);

        if ($request->hasFile('cover')) {
            $this->deleteCover($book);
            $data['cover'] = $this->storeCover($request->file('cover'));
        } elseif ($request->boolean('remove_cover')) {
            $this->deleteCover($book);
            $data['cover'] = null;
        }

        $book->update($data);

        return response()->json($book);
    }

    /**
     * Remove the specified book along with its stored cover file.
     */
    public function destroy(int|string $id): JsonResponse
    {
        $book = $this->findBook($id);
        $this->deleteCover($book);
        $book->delete();

        return response()->json(['message' => 'Buku berhasil dihapus']);
    }

    /**
     * Stream the book cover image from private local storage.
     */
    public function cover(int|string $id): StreamedResponse
    {
        $book = $this->findBook($id);

        if (! $book->cover || ! Storage::disk('local')->exists($book->cover)) {
            abort(404, 'Sampul buku tidak ditemukan');
        }

        return Storage::disk('local')->response(
            $book->cover,
            basename($book->cover),
            [],
            'inline'
        );
    }

    /**
     * Find a book by ID or abort with 404.
     */
    private function findBook(int|string $id): Book
    {
        $book = Book::find($id);

        if (! $book) {
            abort(404, 'Buku tidak ditemukan');
        }

        return $book;
    }

    /**
     * Store the uploaded cover file in private storage and return its path.
     */
    private function storeCover(UploadedFile $file): string
    {
        return $file->store('covers', 'local');
    }

    /**
     * Delete the existing cover file from private storage if present.
     */
    private function deleteCover(Book $book): void
    {
        if ($book->cover) {
            Storage::disk('local')->delete($book->cover);
        }
    }
}

