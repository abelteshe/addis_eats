# Chapter 3.8 — File Storage & Image Processing Security

> **Module:** `03-advanced` | **Prerequisites:** Modules 1–2  
> **Laravel Topics Covered:** File Storage, Images  
> **Campus Stage:** Feeds [Stage 9 — Advanced Laravel Features](../05-campus-project/stage-09-advanced-laravel-features.md) (Course Syllabus PDFs & Sanitized Cover Images)

---

## Learning Objectives

By the end of this chapter, you will be able to:

1. Trace `multipart/form-data` uploads through Nginx (`client_max_body_size`), `php.ini` (`post_max_size`, `upload_max_filesize`), and Laravel validation (`mimes`, `mimetypes`, `max`, `dimensions`).
2. Explain why client filenames and `Content-Type` headers are untrusted—and store files securely using `hashName()` on **`private` / `s3` disks** instead of `public/`.
3. Serve authorized private downloads via controller streaming (`Storage::disk('private')->download(...)`) or **S3 `temporaryUrl()`** / signed routes.
4. Strip embedded metadata/EXIF payloads and resize images safely by **re-encoding** uploaded images (`intervention/image` or GD/Imagick), testing everything with **`Storage::fake()`**.

---

## 1. Upload Transport & Limits

File uploads arrive as `multipart/form-data` (boundary-separated raw byte parts), **not** JSON. Four limits govern an upload in strict order:
1. **Nginx:** `client_max_body_size 10M;` (rejects early with `413 Payload Too Large` HTML unless configured).
2. **PHP `post_max_size`:** Must exceed `upload_max_filesize`.
3. **PHP `upload_max_filesize`:** Caps individual file size.
4. **Laravel FormRequest:** `'file' => ['required', 'file', 'mimetypes:application/pdf', 'max:5120']` (`5120` KB = 5 MB).

---

## 2. Filesystem Abstraction & Storage Security

### 2.1 Private vs. Public Disks (`config/filesystems.php`)

- **Never trust `$file->getClientOriginalName()`** (`../../.env` path traversal!) or `$file->getClientMimeType()` (client-spoofed header!).
- **Inspect real magic bytes:** Laravel's `mimes` / `mimetypes` rule uses Symfony `MimeTypes` (`finfo`) on the temp file bytes.
- **Store with generated hash names on a `private` disk** (`storage/app/private`, *not* `public/storage` symlinked to the web!):

```php
// Generates safe random filename like "syllabi/k9Lm2Qp8xYz...pdf" on private disk
$path = $request->file('syllabus')->store('syllabi', 'private');
```

### 2.2 Authorized Downloads & Orphan Cleanup

Protect course syllabus downloads behind a Policy (`CoursePolicy::view`) and stream directly without loading into PHP RAM:

```php
public function downloadSyllabus(Course $course): StreamedResponse
{
    Gate::authorize('view', $course);

    abort_if($course->syllabus_path === null, 404, 'No syllabus uploaded.');

    return Storage::disk('private')->download(
        $course->syllabus_path,
        Str::slug($course->code) . '-syllabus.pdf',
    );
}
```

When replacing a syllabus or image, delete the old file **only after** the database update commits (`Storage::disk('private')->delete($oldPath)`).

---

## 3. Image Processing & Re-Encoding Security

Raw uploaded images (`.jpg`, `.png`) can hide EXIF GPS coordinates, polyglot PHP comments, or decompression bombs (`100000x100000` dimensions).

**Defensive Pipeline:**
1. Validate dimensions first (`Rule::dimensions()->maxWidth(4000)->maxHeight(4000)`).
2. **Decode and re-encode** pixels to WebP/JPEG via `intervention/image` (`composer require intervention/image`) or native GD (`imagecreatefromstring` + `imagewebp`). Re-encoding strips all EXIF GPS metadata and trailing non-pixel payloads automatically!

```php
// Example image sanitization & resizing using Intervention Image v3
use Intervention\Image\Laravel\Facades\Image;

$encoded = Image::read($request->file('cover')->getRealPath())
    ->scaleDown(width: 1200)
    ->toWebp(quality: 82);

$path = 'course-covers/' . Str::ulid() . '.webp';
Storage::disk('private')->put($path, (string) $encoded);
```

### Testing Uploads Without Disk Pollution

```php
Storage::fake('private');
$file = UploadedFile::fake()->create('syllabus.pdf', 200, 'application/pdf');

$this->actingAs($lecturer)
    ->postJson("/api/v1/courses/{$course->id}/syllabus", ['syllabus' => $file])
    ->assertOk();

Storage::disk('private')->assertExists($course->fresh()->syllabus_path);
```

---

## 4. Common Mistakes & Assessment Q&A

- **Mistake 1:** Saving uploads with `storeAs('syllabi', $file->getClientOriginalName(), 'public')`—risks path traversal/overwrites and exposes private files to anyone guessing URLs.
- **Mistake 2:** Deleting the old file *before* saving the new path to PostgreSQL—if DB fails, both old and new references break.
- **Mistake 3:** Storing raw uploaded images without dimension limits or pixel re-encoding (leaks EXIF GPS/camera data and risks polyglot payloads).

**Q1. Why does storing an uploaded image via `Image::read(...)->toWebp()` improve security beyond `Rule::imageFile()`?**  
> **Answer:** Decoding pixels and re-encoding into a fresh image strips embedded EXIF metadata (such as GPS coordinates) and discards any malicious trailing bytes or polyglot scripts attached to the original file container.

**Q2. Why should sensitive uploads (student ID docs, course syllabi) live on the `private` disk rather than `public`?**  
> **Answer:** Files on the `public` disk (`storage/app/public` symlinked to `public/storage`) are served directly by Nginx bypassing Laravel middleware and Policies. Files on `private` require either a Policy-protected controller stream or a short-lived signed/temporary URL.

---

## 5. Exercises

1. **MIME Spoofing Rejection:** Rename a plain `.txt` file to `fake.pdf`, upload it to an endpoint enforcing `'mimetypes:application/pdf'`, and verify Laravel rejects it with `422`.
2. **Private Disk Test:** Write a Pest test using `Storage::fake('private')` asserting an uploaded syllabus is stored with a hashed filename and downloadable only by authorized users.

---

## Official References

- [Laravel 13.x Documentation — File Storage](https://laravel.com/docs/13.x/filesystem)
- [Laravel 13.x Documentation — Validation: File Rules](https://laravel.com/docs/13.x/validation#validating-files)
