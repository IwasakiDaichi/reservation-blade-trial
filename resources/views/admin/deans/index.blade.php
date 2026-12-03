<x-app-layout>
    <x-slot name="header">
        <h2 class="text-xl font-semibold text-gray-800">Deans</h2>
    </x-slot>

    <div class="py-8">
        <div class="mx-auto max-w-5xl px-4">

            @if (session('error'))
                <div class="mb-4 rounded bg-red-100 p-4 text-red-800">{{ session('error') }}</div>
            @endif

            @if (session('success'))
                <div class="mb-4 rounded bg-green-100 p-4 text-green-800">{{ session('success') }}</div>
            @endif

            <p class="mb-6 max-w-3xl text-sm leading-6 text-gray-600">
                A student's request goes to the dean of the student's department first. Once the dean approves, it comes to CPDO.
                A department without a dean account sends its requests straight to CPDO.
                Deans sign in from the home page with <strong>Dean sign in</strong> using the email you add here.
            </p>

            {{-- Add a dean --}}
            <form method="POST" action="{{ route('admin.deans.store') }}" class="mb-8 grid gap-4 rounded-lg bg-white p-5 shadow-sm sm:grid-cols-2 lg:grid-cols-4 lg:items-end">
                @csrf
                <div>
                    <label for="dean_name" class="block text-sm font-medium text-gray-700">Name</label>
                    <input id="dean_name" name="name" value="{{ old('name') }}" required maxlength="255" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm">
                    @error('name')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
                </div>

                <div>
                    <label for="dean_email" class="block text-sm font-medium text-gray-700">Email</label>
                    <input id="dean_email" type="email" name="email" value="{{ old('email') }}" required maxlength="255" placeholder="name@e.ubaguio.edu" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm">
                    @error('email')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
                </div>

                <div>
                    <label for="dean_department" class="block text-sm font-medium text-gray-700">Department</label>
                    <select id="dean_department" name="department_id" required class="mt-1 block w-full rounded-md border-gray-300 shadow-sm">
                        <option value="">Choose a department</option>
                        @foreach ($departments as $department)
                            <option value="{{ $department->id }}" @selected((string) old('department_id') === (string) $department->id)>{{ $department->name }}</option>
                        @endforeach
                    </select>
                    @error('department_id')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
                </div>

                <button type="submit" class="rounded-md bg-[#B21F24] px-4 py-2 text-sm font-semibold text-white hover:bg-[#8A151B]">Add dean</button>
            </form>

            {{-- Departments and their deans --}}
            <div class="overflow-x-auto rounded-lg bg-white shadow-sm">
                <table class="w-full text-left">
                    <thead class="bg-gray-100">
                        <tr>
                            <th class="p-3">Department</th>
                            <th class="p-3">Dean</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($departments as $department)
                            <tr class="border-t align-top">
                                <td class="p-3">{{ $department->name }}</td>
                                <td class="p-3">
                                    @forelse ($department->deans as $dean)
                                        <div class="mb-2 flex items-center justify-between gap-4">
                                            <div>
                                                {{ $dean->name }}
                                                <div class="text-sm text-gray-500">{{ $dean->email }}</div>
                                            </div>
                                            <form method="POST" action="{{ route('admin.deans.destroy', $dean) }}"
                                                onsubmit="return confirm('Remove this dean? Requests still waiting for the dean will go to CPDO if the department has no other dean.');">
                                                @csrf
                                                @method('DELETE')
                                                <button class="text-sm font-semibold text-red-700 hover:underline">Remove</button>
                                            </form>
                                        </div>
                                    @empty
                                        <span class="text-sm text-gray-400">No dean yet - requests go straight to CPDO.</span>
                                    @endforelse
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</x-app-layout>
