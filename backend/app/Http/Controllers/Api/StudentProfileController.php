<?php
namespace App\Http\Controllers\Api;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use App\Models\StudentProfile;

class StudentProfileController extends Controller
{
    private function ensureStudent(Request $request): void
    {
        if (!$request->user()->hasRole('student')) {
            abort(403, 'فقط دانشجویان می‌توانند به پروفایل تحصیلی دسترسی داشته باشند.');
        }
    }

    public function show(Request $request)
    {
        $this->ensureStudent($request);

        $profile = StudentProfile::where(
            'user_id',
            $request->user()->id
        )->first();

        return response()->json([
            'success' => true,
            'profile' => $profile,
        ]);
    }

    public function update(Request $request)
    {
        $this->ensureStudent($request);

        $user = $request->user();

        $validated = $request->validate([
            'student_id' => [
                'nullable',
                'string',
                'max:50',
                Rule::unique('student_profiles', 'student_id')
                    ->ignore(
                        StudentProfile::where('user_id', $user->id)
                            ->value('id')
                    ),
            ],
            'academic_group' => ['nullable', 'string', 'max:255'],
            'semester_of_entry' => ['nullable', 'string', 'max:50'],
            'field_of_study' => ['nullable', 'string', 'max:255'],
            'specialization' => ['nullable', 'string', 'max:255'],
            'degree_level' => ['nullable', Rule::in(['associate', 'bachelor'])],
            'education_system' => ['nullable', Rule::in(['day', 'evening'])],
            'admission_year' => ['nullable', 'integer', 'min:1300', 'max:1500'],
            'completed_credits' => ['nullable', 'integer', 'min:0', 'max:300'],
            'postal_address' => ['nullable', 'string', 'max:2000'],
            'landline' => ['nullable', 'string', 'max:30'],
            'mobile' => ['nullable', 'string', 'max:30'],
        ]);

        $profile = StudentProfile::updateOrCreate(
            ['user_id' => $user->id],
            $validated
        );

        return response()->json([
            'success' => true,
            'message' => 'اطلاعات تحصیلی با موفقیت ذخیره شد.',
            'profile' => $profile,
        ]);
    }
}
