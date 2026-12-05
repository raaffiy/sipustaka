<?php

namespace Tests\Feature;

use App\Models\Book;
use App\Models\Loan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SiPustakaApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_register_login_view_profile_and_logout(): void
    {
        $registerResponse = $this->postJson('/api/auth/register', [
            'name' => 'Budi Santoso',
            'email' => 'budi@example.com',
            'password' => 'praktikum123',
        ]);

        $registerResponse->assertStatus(201)
            ->assertJsonPath('message', 'Registrasi berhasil')
            ->assertJsonPath('user.email', 'budi@example.com');

        $user = User::where('email', 'budi@example.com')->firstOrFail();
        $this->assertTrue(Hash::check('praktikum123', $user->password));

        $duplicateResponse = $this->postJson('/api/auth/register', [
            'name' => 'Budi Santoso',
            'email' => 'budi@example.com',
            'password' => 'praktikum123',
        ]);

        $duplicateResponse->assertStatus(409)
            ->assertJsonPath('message', 'Email sudah terdaftar');

        $wrongLoginResponse = $this->postJson('/api/auth/login', [
            'email' => 'budi@example.com',
            'password' => 'salah123',
        ]);

        $wrongLoginResponse->assertStatus(401)
            ->assertJsonPath('message', 'Email atau password salah');

        $loginResponse = $this->postJson('/api/auth/login', [
            'email' => 'budi@example.com',
            'password' => 'praktikum123',
        ]);

        $loginResponse->assertStatus(200)
            ->assertJsonStructure(['message', 'token_type', 'access_token', 'user']);

        $token = $loginResponse->json('access_token');

        $this->withToken($token)
            ->getJson('/api/auth/me')
            ->assertStatus(200)
            ->assertJsonPath('email', 'budi@example.com');

        $this->withToken($token)
            ->postJson('/api/auth/logout')
            ->assertStatus(200)
            ->assertJsonPath('message', 'Logout berhasil');

        app('auth')->forgetGuards();

        $this->withToken($token)
            ->getJson('/api/auth/me')
            ->assertStatus(401);
    }

    public function test_books_can_be_viewed_publicly_and_require_auth_for_mutations(): void
    {
        $book = Book::create([
            'judul' => 'Pemrograman Web Laravel',
            'penulis' => 'Budi Raharjo',
            'penerbit' => 'Informatika',
            'tahun_terbit' => 2025,
            'stok' => 10,
        ]);

        $this->getJson('/api/books')
            ->assertStatus(200)
            ->assertJsonCount(1)
            ->assertJsonPath('0.judul', 'Pemrograman Web Laravel');

        $this->getJson("/api/books/{$book->id}")
            ->assertStatus(200)
            ->assertJsonPath('judul', 'Pemrograman Web Laravel');

        $this->getJson('/api/books/9999')
            ->assertStatus(404);

        $this->postJson('/api/books', [
            'judul' => 'Tanpa Token',
            'penulis' => 'Anonim',
            'penerbit' => 'Pustaka',
            'tahun_terbit' => 2024,
            'stok' => 5,
        ])->assertStatus(401);

        $this->patchJson("/api/books/{$book->id}", ['stok' => 8])
            ->assertStatus(401);

        $this->deleteJson("/api/books/{$book->id}")
            ->assertStatus(401);
    }

    public function test_book_validation_rejects_empty_and_invalid_inputs_with_422(): void
    {
        $user = User::factory()->create();
        $token = $user->createToken('api-token')->plainTextToken;

        $this->withToken($token)
            ->postJson('/api/books', [
                'judul' => '',
                'penulis' => 'Penulis',
                'penerbit' => 'Penerbit',
                'tahun_terbit' => 'bukan-tahun',
                'stok' => 'sepuluh',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['judul', 'tahun_terbit', 'stok']);
    }

    public function test_book_cover_upload_replacement_serving_and_cleanup(): void
    {
        Storage::fake('local');

        $user = User::factory()->create();
        $token = $user->createToken('api-token')->plainTextToken;

        // Invalid extension rejected with 422
        $invalidFile = UploadedFile::fake()->create('sketch.ino', 100, 'text/plain');
        $this->withToken($token)
            ->post('/api/books', [
                'judul' => 'Buku Salah Format',
                'penulis' => 'Penulis',
                'penerbit' => 'Penerbit',
                'tahun_terbit' => 2025,
                'stok' => 3,
                'cover' => $invalidFile,
            ], ['Accept' => 'application/json'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['cover']);

        // Oversized cover (> 2048 KB) rejected with 422
        $tooBigFile = UploadedFile::fake()->image('big.jpg')->size(2500);
        $this->withToken($token)
            ->post('/api/books', [
                'judul' => 'Buku File Besar',
                'penulis' => 'Penulis',
                'penerbit' => 'Penerbit',
                'tahun_terbit' => 2025,
                'stok' => 3,
                'cover' => $tooBigFile,
            ], ['Accept' => 'application/json'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['cover']);

        // Valid cover upload
        $coverOne = UploadedFile::fake()->image('cover1.jpg', 300, 400);
        $createResponse = $this->withToken($token)
            ->post('/api/books', [
                'judul' => 'Basis Data Modern',
                'penulis' => 'Andi Pratama',
                'penerbit' => 'Telkom Press',
                'tahun_terbit' => 2025,
                'stok' => 7,
                'cover' => $coverOne,
            ], ['Accept' => 'application/json']);

        $createResponse->assertStatus(201)
            ->assertJsonMissingPath('cover');

        $bookId = $createResponse->json('id');
        $book = Book::findOrFail($bookId);
        $firstCoverPath = $book->cover;

        $this->assertNotNull($firstCoverPath);
        Storage::disk('local')->assertExists($firstCoverPath);
        $this->assertSame(url("/api/books/{$bookId}/cover"), $createResponse->json('cover_url'));

        // Public cover endpoint works without token
        $this->get("/api/books/{$bookId}/cover")
            ->assertStatus(200);

        // Replace cover using POST + _method=PATCH
        $coverTwo = UploadedFile::fake()->image('cover2.png', 300, 400);
        $this->withToken($token)
            ->post("/api/books/{$bookId}", [
                '_method' => 'PATCH',
                'judul' => 'Basis Data Modern Edisi 2',
                'cover' => $coverTwo,
            ], ['Accept' => 'application/json'])
            ->assertStatus(200)
            ->assertJsonPath('judul', 'Basis Data Modern Edisi 2');

        $book->refresh();
        $secondCoverPath = $book->cover;

        $this->assertNotNull($secondCoverPath);
        $this->assertNotSame($firstCoverPath, $secondCoverPath);
        Storage::disk('local')->assertMissing($firstCoverPath);
        Storage::disk('local')->assertExists($secondCoverPath);

        // Remove cover using remove_cover=true
        $this->withToken($token)
            ->patchJson("/api/books/{$bookId}", [
                'remove_cover' => true,
            ])
            ->assertStatus(200)
            ->assertJsonPath('cover_url', null);

        Storage::disk('local')->assertMissing($secondCoverPath);

        // Upload another cover then delete book to verify delete cleanup
        $coverThree = UploadedFile::fake()->image('cover3.jpg', 300, 400);
        $this->withToken($token)
            ->post("/api/books/{$bookId}", [
                '_method' => 'PATCH',
                'cover' => $coverThree,
            ], ['Accept' => 'application/json'])
            ->assertStatus(200);

        $book->refresh();
        $thirdCoverPath = $book->cover;
        Storage::disk('local')->assertExists($thirdCoverPath);

        // Deleting book removes cover file
        $this->withToken($token)
            ->deleteJson("/api/books/{$bookId}")
            ->assertStatus(200)
            ->assertJsonPath('message', 'Buku berhasil dihapus');

        Storage::disk('local')->assertMissing($thirdCoverPath);
        $this->get("/api/books/{$bookId}/cover")
            ->assertStatus(404);
    }

    public function test_loans_require_authentication_and_enforce_owner_authorization(): void
    {
        $budi = User::factory()->create(['email' => 'budi@example.com']);
        $andi = User::factory()->create(['email' => 'andi@example.com']);

        $tokenBudi = $budi->createToken('api-token')->plainTextToken;
        $tokenAndi = $andi->createToken('api-token')->plainTextToken;

        $book = Book::create([
            'judul' => 'Algoritma & Struktur Data',
            'penulis' => 'Rinaldi Munir',
            'penerbit' => 'Informatika',
            'tahun_terbit' => 2023,
            'stok' => 4,
        ]);

        // Unauthenticated requests rejected with 401
        $this->getJson('/api/loans')->assertStatus(401);
        $this->postJson('/api/loans', ['book_id' => $book->id])->assertStatus(401);

        // Validation error (422) on invalid status or missing fields
        $this->withToken($tokenBudi)
            ->postJson('/api/loans', [
                'book_id' => 9999,
                'tanggal_pinjam' => 'bukan-tanggal',
                'status' => 'Hilang',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['book_id', 'tanggal_pinjam', 'status']);

        // Budi creates loan
        $createLoanResponse = $this->withToken($tokenBudi)
            ->postJson('/api/loans', [
                'book_id' => $book->id,
                'tanggal_pinjam' => '2026-12-01',
                'tanggal_kembali' => '2026-12-08',
                'status' => 'Dipinjam',
            ]);

        $createLoanResponse->assertStatus(201)
            ->assertJsonPath('user_id', $budi->id)
            ->assertJsonPath('book_id', $book->id)
            ->assertJsonPath('status', 'Dipinjam');

        $loanId = $createLoanResponse->json('id');

        $this->withToken($tokenBudi)
            ->getJson('/api/loans')
            ->assertStatus(200)
            ->assertJsonCount(1);

        $this->withToken($tokenBudi)
            ->getJson("/api/loans/{$loanId}")
            ->assertStatus(200)
            ->assertJsonPath('id', $loanId);

        // Andi cannot update or delete Budi's loan (403)
        app('auth')->forgetGuards();
        $this->withToken($tokenAndi)
            ->patchJson("/api/loans/{$loanId}", ['status' => 'Dikembalikan'])
            ->assertStatus(403);

        $this->withToken($tokenAndi)
            ->deleteJson("/api/loans/{$loanId}")
            ->assertStatus(403);

        // Budi can update and delete his own loan
        app('auth')->forgetGuards();
        $this->withToken($tokenBudi)
            ->patchJson("/api/loans/{$loanId}", [
                'status' => 'Dikembalikan',
                'tanggal_kembali' => '2026-12-05',
            ])
            ->assertStatus(200)
            ->assertJsonPath('status', 'Dikembalikan')
            ->assertJsonPath('tanggal_kembali', '2026-12-05');

        $this->withToken($tokenBudi)
            ->deleteJson("/api/loans/{$loanId}")
            ->assertStatus(200)
            ->assertJsonPath('message', 'Data peminjaman berhasil dihapus');

        $this->assertDatabaseMissing('loans', ['id' => $loanId]);
    }

    public function test_cors_headers_are_returned_for_frontend_origin(): void
    {
        $response = $this->options('/api/books', [], [
            'Origin' => 'http://localhost:5173',
            'Access-Control-Request-Method' => 'GET',
        ]);

        $response->assertStatus(204)
            ->assertHeader('Access-Control-Allow-Origin', 'http://localhost:5173');
    }
}
