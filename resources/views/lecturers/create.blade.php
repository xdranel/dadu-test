<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">
            {{ __('Tambah Data Dosen Baru (Lecturer)') }}
        </h2>
    </x-slot>

    <div class="py-12">
        <div class="max-w-4xl mx-auto sm:px-6 lg:px-8">
            <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg">
                <div class="p-6 text-gray-900 border-b border-gray-200">
                    
                    <form action="{{ route('lecturers.store') }}" method="POST">
                        @csrf

                        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
                            
                            <!-- Nama -->
                            <div>
                                <label class="block text-sm font-medium text-gray-700">Nama <span class="text-red-500">*</span></label>
                                <input type="text" name="name" value="{{ old('name') }}" required placeholder="Contoh: Budi Santoso"
                                    class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-[#DA2D3B] focus:ring focus:ring-[#DA2D3B]/20">
                                @error('name') <span class="text-red-500 text-xs">{{ $message }}</span> @enderror
                            </div>

                            <!-- Kode Dosen -->
                            <div>
                                <label class="block text-sm font-medium text-gray-700">Kode Dosen <span class="text-red-500">*</span></label>
                                <input type="text" name="lecturer_code" value="{{ old('lecturer_code') }}" required placeholder="Contoh: ICB"
                                    class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-[#DA2D3B] focus:ring focus:ring-[#DA2D3B]/20">
                                @error('lecturer_code') <span class="text-red-500 text-xs">{{ $message }}</span> @enderror
                            </div>

                            <!-- Status Aktif -->
                            <div>
                                <label class="block text-sm font-medium text-gray-700">Status Aktif</label>
                                <select name="active_status"
                                    class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-[#DA2D3B] focus:ring focus:ring-[#DA2D3B]/20">
                                    <option value="">- Pilih Status Aktif -</option>
                                    @foreach (\App\Models\Lecturer::ACTIVE_STATUS_OPTIONS as $status)
                                        <option value="{{ $status }}" {{ old('active_status') === $status ? 'selected' : '' }}>
                                            {{ $status }}
                                        </option>
                                    @endforeach
                                </select>
                                @error('active_status') <span class="text-red-500 text-xs">{{ $message }}</span> @enderror
                            </div>

                            <!-- NIP YPT -->
                            <div>
                                <label class="block text-sm font-medium text-gray-700">NIP YPT</label>
                                <input type="text" name="nip_ypt" value="{{ old('nip_ypt') }}"
                                    class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-[#DA2D3B] focus:ring focus:ring-[#DA2D3B]/20">
                                @error('nip_ypt') <span class="text-red-500 text-xs">{{ $message }}</span> @enderror
                            </div>

                            <!-- NIDN -->
                            <div>
                                <label class="block text-sm font-medium text-gray-700">NIDN</label>
                                <input type="text" name="nidn" value="{{ old('nidn') }}"
                                    class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-[#DA2D3B] focus:ring focus:ring-[#DA2D3B]/20">
                                @error('nidn') <span class="text-red-500 text-xs">{{ $message }}</span> @enderror
                            </div>

                            <!-- NUPTK -->
                            <div>
                                <label class="block text-sm font-medium text-gray-700">NUPTK</label>
                                <input type="text" name="nuptk" value="{{ old('nuptk') }}"
                                    class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-[#DA2D3B] focus:ring focus:ring-[#DA2D3B]/20">
                                @error('nuptk') <span class="text-red-500 text-xs">{{ $message }}</span> @enderror
                            </div>

                            <!-- Gelar Depan -->
                            <div>
                                <label class="block text-sm font-medium text-gray-700">Gelar Depan</label>
                                <input type="text" name="front_title" value="{{ old('front_title') }}" placeholder="Contoh: Dr."
                                    class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-[#DA2D3B] focus:ring focus:ring-[#DA2D3B]/20">
                                @error('front_title') <span class="text-red-500 text-xs">{{ $message }}</span> @enderror
                            </div>

                            <!-- Gelar Belakang -->
                            <div>
                                <label class="block text-sm font-medium text-gray-700">Gelar Belakang</label>
                                <input type="text" name="back_title" value="{{ old('back_title') }}" placeholder="Contoh: S.Kom., M.T."
                                    class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-[#DA2D3B] focus:ring focus:ring-[#DA2D3B]/20">
                                @error('back_title') <span class="text-red-500 text-xs">{{ $message }}</span> @enderror
                            </div>

                            <!-- Email Domain -->
                            <div>
                                <label class="block text-sm font-medium text-gray-700">Email Domain</label>
                                <input type="email" name="email_domain" value="{{ old('email_domain') }}" placeholder="Contoh: dosen@telkomuniversity.ac.id"
                                    class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-[#DA2D3B] focus:ring focus:ring-[#DA2D3B]/20">
                                @error('email_domain') <span class="text-red-500 text-xs">{{ $message }}</span> @enderror
                            </div>

                            <!-- No HP, COE, KK -->
                            @foreach (['phone' => 'No HP', 'coe' => 'COE (Center of Excellence)', 'kk' => 'KK (Kelompok Keahlian)'] as $f => $lbl)
                            <div>
                                <label class="block text-sm font-medium text-gray-700">{{ $lbl }}</label>
                                <input type="text" name="{{ $f }}" value="{{ old($f) }}"
                                    class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-[#DA2D3B] focus:ring focus:ring-[#DA2D3B]/20">
                                @error($f)<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
                            </div>
                            @endforeach

                            <!-- JFA -->
                            <div>
                                <label class="block text-sm font-medium text-gray-700">JFA</label>
                                <input type="text" name="jfa" value="{{ old('jfa') }}" placeholder="Contoh: Lektor"
                                    class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-[#DA2D3B] focus:ring focus:ring-[#DA2D3B]/20">
                                @error('jfa') <span class="text-red-500 text-xs">{{ $message }}</span> @enderror
                            </div>

                            <!-- Bidang Keilmuan -->
                            <div>
                                <label class="block text-sm font-medium text-gray-700">Bidang Keilmuan</label>
                                <input type="text" name="academic_interest" value="{{ old('academic_interest') }}"
                                    class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-[#DA2D3B] focus:ring focus:ring-[#DA2D3B]/20">
                                @error('academic_interest') <span class="text-red-500 text-xs">{{ $message }}</span> @enderror
                            </div>

                            <!-- PRODI -->
                            <div>
                                <label class="block text-sm font-medium text-gray-700">PRODI</label>
                                <select name="study_program" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-[#DA2D3B] focus:ring focus:ring-[#DA2D3B]/20">
                                    <option value="">- Pilih Prodi -</option>
                                    @foreach (\App\Constants\ProdiList::ALL as $p)
                                        <option value="{{ $p }}" {{ old('study_program') === $p ? 'selected' : '' }}>
                                            {{ $p }}
                                        </option>
                                    @endforeach
                                </select>
                                @error('study_program') <span class="text-red-500 text-xs">{{ $message }}</span> @enderror
                            </div>

                            <!-- Status Kepegawaian -->
                            <div>
                                <label class="block text-sm font-medium text-gray-700">Status Kepegawaian</label>
                                <select name="employment_status"
                                    class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-[#DA2D3B] focus:ring focus:ring-[#DA2D3B]/20">
                                    <option value="">- Pilih Status -</option>
                                    @foreach (\App\Models\Lecturer::EMPLOYMENT_STATUS_OPTIONS as $status)
                                        <option value="{{ $status }}" {{ old('employment_status') === $status ? 'selected' : '' }}>
                                            {{ $status }}
                                        </option>
                                    @endforeach
                                </select>
                                @error('employment_status') <span class="text-red-500 text-xs">{{ $message }}</span> @enderror
                            </div>

                        </div>

                        <!-- Buttons -->
                        <div class="mt-6 flex items-center justify-end gap-3">
                            <a href="{{ route('lecturers.index') }}" class="text-gray-600 hover:text-gray-900 font-medium px-4 py-2">Batal</a>
                            <button type="submit" class="bg-blue-600 hover:bg-blue-700 text-white font-bold py-2 px-6 rounded shadow">
                                Simpan Data
                            </button>
                        </div>
                    </form>

                </div>
            </div>
        </div>
    </div>
</x-app-layout>