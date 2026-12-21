@php
    $singleDivisi = $divisiPegawai ?? null;
    $divisionsList = $managedDivisions ?? collect();
@endphp

<div class="card overflow-hidden">
    <!-- Toolbar -->
    <div class="p-5 border-b border-gray-100 flex flex-col sm:flex-row justify-between items-start sm:items-center gap-3 bg-white">
        <div>
            <h2 class="text-base font-bold text-gray-900 flex items-center gap-2">
                <span>Kuota, Deskripsi &amp; Kerjaan Divisi</span>
            </h2>
            <p class="text-xs text-gray-500 mt-0.5">
                @if($singleDivisi)
                    Atur kapasitas kuota kursi bersamaan, deskripsi tugas, dan daftar kerjaan untuk <strong>{{ $singleDivisi->nama_divisi }}</strong>.
                @else
                    Atur kapasitas kuota kursi bersamaan, deskripsi tugas, dan daftar kerjaan untuk setiap divisi.
                @endif
            </p>
        </div>

        @if($singleDivisi)
            <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-semibold border {{ $singleDivisi->is_active ? 'bg-emerald-50 text-emerald-700 border-emerald-200' : 'bg-gray-100 text-gray-600 border-gray-200' }}">
                <span class="w-2 h-2 rounded-full {{ $singleDivisi->is_active ? 'bg-emerald-500' : 'bg-gray-400' }}" aria-hidden="true"></span>
                {{ $singleDivisi->is_active ? 'Aktif Menerima' : 'Nonaktif' }}
            </span>
        @endif
    </div>

    @if($singleDivisi)
        @php
            $terisiCount = $singleDivisi->terisi_saat_ini;
            $kuotaMax = max(1, (int) $singleDivisi->kuota);
            $percentage = min(100, round(($terisiCount / $kuotaMax) * 100));
            $initialActivities = old('aktivitas', $singleDivisi->aktivitas_list);
            if (!is_array($initialActivities) || count($initialActivities) === 0) {
                $initialActivities = [''];
            }
        @endphp

        <div class="p-5 bg-[#fbfcfd] space-y-5">
            <!-- Ringkasan Kuota Divisi -->
            <div class="card p-4 sm:p-5 bg-white border border-gray-100 space-y-3">
                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                    <div class="flex items-center gap-2.5">
                        <div class="w-9 h-9 rounded-lg bg-teal-50 text-teal-700 font-bold flex items-center justify-center text-xs shrink-0 border border-teal-100" aria-hidden="true">
                            <i class="fa-solid fa-network-wired"></i>
                        </div>
                        <div>
                            <h3 class="font-bold text-sm text-gray-900">{{ $singleDivisi->nama_divisi }}</h3>
                            <p class="text-[11px] text-gray-500">Kapasitas peserta magang aktif saat ini</p>
                        </div>
                    </div>
                    <div class="text-xs font-bold text-gray-900">
                        {{ $terisiCount }} / {{ $singleDivisi->kuota }} Orang
                        <span class="font-medium text-gray-500">(Sisa {{ $singleDivisi->sisa_kuota }})</span>
                    </div>
                </div>
                <div class="h-2 w-full rounded-full bg-gray-100 overflow-hidden" role="progressbar" aria-valuenow="{{ $percentage }}" aria-valuemin="0" aria-valuemax="100" aria-label="Persentase kuota terisi">
                    <div class="h-full rounded-full transition-all duration-300 {{ $percentage >= 100 ? 'bg-rose-500' : ($percentage >= 70 ? 'bg-amber-500' : 'bg-teal-500') }}" style="width: {{ $percentage }}%"></div>
                </div>
            </div>

            <!-- Form Pengaturan Kuota, Deskripsi & Aktivitas -->
            <form method="POST" action="{{ route('pegawai.divisi.update', $singleDivisi->id) }}" class="card p-5 bg-white border border-gray-100 space-y-5">
                @csrf
                @method('PUT')

                <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                    <div>
                        <label for="pegawaiKuotaInput" class="block text-xs font-semibold text-gray-800 mb-1.5">Kapasitas Kuota Kursi (Bersamaan)</label>
                        <input type="number" id="pegawaiKuotaInput" name="kuota" min="1" max="100" required
                            value="{{ old('kuota', $singleDivisi->kuota) }}"
                            class="w-full px-3 py-2.5 text-sm font-semibold text-gray-900 border border-gray-200 rounded-lg focus:outline-none focus:border-gray-900 focus:ring-2 focus:ring-gray-900/10">
                        <p class="text-[11px] text-gray-500 mt-1">Jumlah maksimal peserta magang yang aktif bersamaan di divisi ini (1-100 orang).</p>
                    </div>

                    <div class="md:col-span-2">
                        <label for="pegawaiDeskripsiInput" class="block text-xs font-semibold text-gray-800 mb-1.5">Deskripsi Tugas Divisi</label>
                        <textarea id="pegawaiDeskripsiInput" name="deskripsi" rows="3"
                            placeholder="Jelaskan secara singkat bidang pekerjaan divisi ini untuk calon peserta magang..."
                            class="w-full px-3 py-2.5 text-xs text-gray-800 border border-gray-200 rounded-lg focus:outline-none focus:border-gray-900 focus:ring-2 focus:ring-gray-900/10">{{ old('deskripsi', $singleDivisi->deskripsi) }}</textarea>
                    </div>
                </div>

                <!-- Daftar Aktivitas & Kerjaan Magang -->
                <div class="space-y-2.5 pt-4 border-t border-gray-100">
                    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                        <div>
                            <span class="block text-xs font-semibold text-gray-800">Daftar Aktivitas &amp; Kerjaan Magang</span>
                            <p class="text-[11px] text-gray-500">Uraian pekerjaan yang akan dilakukan peserta magang di divisi ini (tampil di halaman pendaftaran).</p>
                        </div>
                        <button type="button" onclick="addPegawaiAktivitasRow('pegawaiInlineAktivitasList')"
                            class="cursor-pointer self-start sm:self-auto px-3 py-2 rounded-lg bg-teal-50 hover:bg-teal-100 text-teal-800 text-xs font-semibold border border-teal-200 transition inline-flex items-center gap-1.5 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-teal-700">
                            <i class="fa-solid fa-plus text-[10px]" aria-hidden="true"></i>
                            <span>Tambah Nomor</span>
                        </button>
                    </div>

                    <div id="pegawaiInlineAktivitasList" class="space-y-2">
                        @foreach($initialActivities as $idx => $act)
                            <div class="pegawai-aktivitas-row flex items-center gap-2">
                                <span class="row-number w-6 h-6 rounded-full bg-gray-100 text-gray-700 font-bold text-[11px] flex items-center justify-center shrink-0 border border-gray-200">
                                    {{ $idx + 1 }}
                                </span>
                                <input type="text" name="aktivitas[]" value="{{ $act }}"
                                    aria-label="Aktivitas atau tugas ke-{{ $idx + 1 }}"
                                    placeholder="Aktivitas / tugas ke-{{ $idx + 1 }}..."
                                    class="flex-1 px-3 py-2 text-xs text-gray-800 border border-gray-200 rounded-lg focus:outline-none focus:border-gray-900 focus:ring-2 focus:ring-gray-900/10 bg-white">
                                <button type="button" onclick="removePegawaiAktivitasRow(this)"
                                    aria-label="Hapus aktivitas nomor {{ $idx + 1 }}"
                                    class="cursor-pointer w-9 h-9 rounded-lg text-gray-500 hover:text-rose-600 hover:bg-rose-50 flex items-center justify-center transition shrink-0 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-rose-600"
                                    title="Hapus nomor ini">
                                    <i class="fa-solid fa-trash-can text-xs" aria-hidden="true"></i>
                                </button>
                            </div>
                        @endforeach
                    </div>
                </div>

                <!-- Status & Tombol Simpan -->
                <div class="pt-4 border-t border-gray-100 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                    <div class="flex items-center gap-2.5">
                        <input type="hidden" name="is_active" value="0">
                        <input type="checkbox" name="is_active" id="pegawaiDivisiIsActive" value="1"
                            {{ old('is_active', $singleDivisi->is_active ? '1' : '0') == '1' ? 'checked' : '' }}
                            class="cursor-pointer w-4 h-4 rounded text-gray-900 border-gray-300 focus:ring-gray-900">
                        <label for="pegawaiDivisiIsActive" class="cursor-pointer text-xs font-medium text-gray-800">
                            Aktifkan pendaftaran magang untuk divisi ini
                        </label>
                    </div>

                    <button type="submit"
                        class="cursor-pointer px-5 py-2.5 rounded-lg bg-gray-900 hover:bg-black text-white text-xs font-semibold shadow-sm transition inline-flex items-center justify-center gap-2 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-gray-900">
                        <i class="fa-solid fa-floppy-disk text-xs" aria-hidden="true"></i>
                        <span>Simpan Perubahan</span>
                    </button>
                </div>
            </form>
        </div>
    @else
        <!-- Pegawai Akses Semua Divisi: Grid Semua Divisi -->
        <div class="p-5 grid grid-cols-1 md:grid-cols-2 gap-4 bg-[#fbfcfd]">
            @forelse ($divisionsList as $div)
                @php
                    $terisiCount = $div->terisi_saat_ini;
                    $kuotaMax = max(1, (int) $div->kuota);
                    $percentage = min(100, round(($terisiCount / $kuotaMax) * 100));
                @endphp
                <div class="card p-5 bg-white border border-gray-100 space-y-3.5">
                    <div class="flex items-start justify-between gap-3">
                        <div class="flex items-center gap-2.5">
                            <div class="w-9 h-9 rounded-lg bg-teal-50 text-teal-700 font-bold flex items-center justify-center text-xs shrink-0 border border-teal-100" aria-hidden="true">
                                <i class="fa-solid fa-network-wired"></i>
                            </div>
                            <div>
                                <h3 class="font-bold text-sm text-gray-900">{{ $div->nama_divisi }}</h3>
                                <span class="text-[11px] {{ $div->is_active ? 'text-emerald-600' : 'text-gray-500' }} font-medium">
                                    ● {{ $div->is_active ? 'Aktif Menerima' : 'Nonaktif' }}
                                </span>
                            </div>
                        </div>
                        <button type="button"
                            onclick="openPegawaiEditDivisi('{{ route('pegawai.divisi.update', $div->id) }}', {{ json_encode($div->nama_divisi) }}, {{ json_encode($div->deskripsi ?? '') }}, {{ (int) $div->kuota }}, {{ $div->is_active ? 'true' : 'false' }}, {{ json_encode($div->aktivitas_list) }})"
                            class="cursor-pointer px-3 py-1.5 border border-gray-200 rounded-lg hover:bg-gray-100 text-gray-700 text-xs font-semibold transition inline-flex items-center gap-1.5 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-gray-900"
                            title="Edit Kuota, Deskripsi & Aktivitas">
                            <i class="fa-solid fa-pen text-[10px]" aria-hidden="true"></i>
                            <span>Edit</span>
                        </button>
                    </div>

                    <p class="text-xs text-gray-600 leading-relaxed">{{ $div->deskripsi ?: 'Belum ada deskripsi rincian tugas.' }}</p>

                    <div class="pt-2 border-t border-gray-100 space-y-1.5">
                        <div class="flex items-center justify-between text-[11px] font-bold text-gray-700">
                            <span class="flex items-center gap-1.5">
                                <i class="fa-solid fa-list-check text-teal-600" aria-hidden="true"></i>
                                Aktivitas / Kerjaan ({{ count($div->aktivitas_list) }} Kegiatan):
                            </span>
                        </div>
                        <ol class="list-decimal list-inside text-[11px] text-gray-600 space-y-1 bg-gray-50/70 p-2.5 rounded-lg border border-gray-100 max-h-36 overflow-y-auto">
                            @forelse($div->aktivitas_list as $act)
                                <li class="leading-relaxed">{{ $act }}</li>
                            @empty
                                <li class="text-gray-500 italic list-none">Belum ada aktivitas ditentukan. Klik Edit untuk menambahkan.</li>
                            @endforelse
                        </ol>
                    </div>

                    <div class="pt-2 border-t border-gray-100 space-y-1.5">
                        <div class="flex justify-between text-xs font-medium">
                            <span class="text-gray-500">Kuota Terisi</span>
                            <span class="text-gray-900 font-bold">{{ $terisiCount }} / {{ $div->kuota }} Orang (Sisa {{ $div->sisa_kuota }})</span>
                        </div>
                        <div class="h-2 w-full rounded-full bg-gray-100 overflow-hidden" role="progressbar" aria-valuenow="{{ $percentage }}" aria-valuemin="0" aria-valuemax="100" aria-label="Persentase kuota terisi {{ $div->nama_divisi }}">
                            <div class="h-full rounded-full transition-all duration-300 {{ $percentage >= 100 ? 'bg-rose-500' : ($percentage >= 70 ? 'bg-amber-500' : 'bg-teal-500') }}" style="width: {{ $percentage }}%"></div>
                        </div>
                    </div>
                </div>
            @empty
                <div class="col-span-2 text-center py-10 text-gray-500 text-xs">
                    Belum ada divisi terdaftar. Hubungi Admin untuk menambahkan divisi.
                </div>
            @endforelse
        </div>
    @endif
</div>
