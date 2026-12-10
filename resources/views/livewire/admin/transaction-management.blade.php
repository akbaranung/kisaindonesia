<div>
    <div class="mb-6">
        <h1 class="text-xl font-bold text-slate-900 dark:text-slate-100">Manajemen Transaksi Kisa Bean</h1>
        <p class="text-xs text-slate-500 dark:text-slate-400">Kelola dan pantau seluruh transaksi pembayaran Duitku pengguna.</p>
    </div>

    {{-- Ringkasan Statistik --}}
    <div class="grid grid-cols-1 md:grid-cols-4 gap-4 mb-6">
        <div class="bg-white dark:bg-slate-900 p-5 rounded-xl border border-slate-200/80 dark:border-slate-800/80 shadow-sm">
            <p class="text-xs text-slate-500 dark:text-slate-400 font-medium uppercase">Total Pendapatan</p>
            <p class="text-2xl font-extrabold text-emerald-600 dark:text-emerald-400 mt-1">Rp {{ number_format($stats['total_revenue']) }}</p>
        </div>
        <div class="bg-white dark:bg-slate-900 p-5 rounded-xl border border-slate-200/80 dark:border-slate-800/80 shadow-sm">
            <p class="text-xs text-slate-500 dark:text-slate-400 font-medium uppercase">Transaksi Sukses</p>
            <p class="text-2xl font-bold text-slate-900 dark:text-slate-100 mt-1">{{ number_format($stats['total_success']) }}</p>
        </div>
        <div class="bg-white dark:bg-slate-900 p-5 rounded-xl border border-slate-200/80 dark:border-slate-800/80 shadow-sm">
            <p class="text-xs text-slate-500 dark:text-slate-400 font-medium uppercase">Menunggu Pembayaran</p>
            <p class="text-2xl font-bold text-amber-600 dark:text-amber-400 mt-1">{{ number_format($stats['total_pending']) }}</p>
        </div>
        <div class="bg-white dark:bg-slate-900 p-5 rounded-xl border border-slate-200/80 dark:border-slate-800/80 shadow-sm">
            <p class="text-xs text-slate-500 dark:text-slate-400 font-medium uppercase">Expired / Gagal</p>
            <p class="text-2xl font-bold text-rose-600 dark:text-rose-400 mt-1">{{ number_format($stats['total_failed']) }}</p>
        </div>
    </div>

    {{-- Filter & Search Bar --}}
    <div
        class="bg-white dark:bg-slate-900 p-4 rounded-xl shadow-sm border border-slate-200/80 dark:border-slate-800/80 mb-6 flex flex-col md:flex-row gap-4 justify-between items-center">
        <div class="w-full md:w-1/3">
            <input wire:model.live.debounce.300ms="search" type="text"
                placeholder="Cari Ref Code, Nama, atau Email User..."
                class="w-full px-4 py-2 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700/80 rounded-lg text-sm text-slate-800 dark:text-slate-100 placeholder:text-slate-400 dark:placeholder:text-slate-500 focus:outline-none focus:ring-2 focus:ring-brand-500" />
        </div>
        <div class="w-full md:w-auto flex gap-2">
            <select wire:model.live="statusFilter"
                class="px-4 py-2 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700/80 rounded-lg text-sm text-slate-700 dark:text-slate-300 focus:outline-none focus:ring-2 focus:ring-brand-500">
                <option value="">Semua Status</option>
                <option value="success">Sukses</option>
                <option value="pending">Pending</option>
                <option value="expired">Expired</option>
            </select>
        </div>
    </div>

    {{-- Tabel Transaksi --}}
    <div class="bg-white dark:bg-slate-900 rounded-2xl shadow-sm border border-slate-200/80 dark:border-slate-800/80 overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-left text-sm text-slate-600 dark:text-slate-400">
                <thead class="bg-slate-100/80 dark:bg-slate-800/40 text-slate-600 dark:text-slate-300 font-bold uppercase text-xs border-b border-slate-200 dark:border-slate-800">
                    <tr>
                        <th class="px-6 py-3">Merchant Ref / Tanggal</th>
                        <th class="px-6 py-3">Pengguna</th>
                        <th class="px-6 py-3">Metode</th>
                        <th class="px-6 py-3">Type</th>
                        <th class="px-6 py-3">Beans / Nominal</th>
                        <th class="px-6 py-3">Status</th>
                        <th class="px-6 py-3 text-center">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-200/80 dark:divide-slate-800/60">
                    @forelse($transactions as $tx)
                        <tr class="hover:bg-slate-50 dark:hover:bg-slate-800/20 transition">
                            <td class="px-6 py-4">
                                <span class="font-mono font-bold text-slate-800 dark:text-slate-200">{{ $tx->reference_code }}</span>
                                <p class="text-xs text-slate-500">{{ $tx->created_at->format('d M Y, H:i') }} WIB</p>
                            </td>
                            <td class="px-6 py-4">
                                <p class="font-semibold text-slate-800 dark:text-slate-200">{{ $tx->user->name ?? 'User Terhapus' }}</p>
                                <p class="text-xs text-slate-500">{{ $tx->user->email ?? '-' }}</p>
                            </td>
                            <td class="px-6 py-4">
                                <span class="uppercase font-semibold text-xs bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-300 border border-slate-200 dark:border-slate-700 px-2 py-1 rounded">
                                    {{ $tx->payment_method ?? 'DUITKU' }}
                                </span>
                            </td>
                            <td class="px-6 py-4">
                                <span class="uppercase font-semibold text-xs bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-300 border border-slate-200 dark:border-slate-700 px-2 py-1 rounded">
                                    {{ $tx->type }}
                                </span>
                            </td>
                            <td class="px-6 py-4">
                                @php
                                    $isPositive = in_array($tx->type, ['topup', 'earn']);
                                @endphp
                                <span
                                    class="text-xs font-black {{ $isPositive ? 'text-brand-600 dark:text-brand-400' : 'text-rose-600 dark:text-rose-400' }}">
                                    {{ $isPositive ? '+' : '-' }}{{ number_format($tx->amount) }} Beans
                                </span>
                                <p class="text-xs text-slate-500 dark:text-slate-400">Rp {{ number_format($tx->gross_amount) }}</p>
                            </td>
                            <td class="px-6 py-4">
                                @if ($tx->status === 'success')
                                    <span
                                        class="bg-emerald-50 dark:bg-emerald-500/10 text-emerald-700 dark:text-emerald-400 border border-emerald-200 dark:border-emerald-500/30 text-xs px-2.5 py-1 rounded-full font-medium">Sukses</span>
                                @elseif($tx->status === 'pending')
                                    <span
                                        class="bg-amber-50 dark:bg-amber-500/10 text-amber-700 dark:text-amber-400 border border-amber-200 dark:border-amber-500/30 text-xs px-2.5 py-1 rounded-full font-medium">Pending</span>
                                @else
                                    <span
                                        class="bg-rose-50 dark:bg-rose-500/10 text-rose-700 dark:text-rose-400 border border-rose-200 dark:border-rose-500/30 text-xs px-2.5 py-1 rounded-full font-medium">Expired</span>
                                @endif
                            </td>
                            <td class="px-6 py-4 text-center">
                                <div class="flex justify-center gap-2">
                                    <button wire:click="openDetail({{ $tx->id }})"
                                        class="px-3 py-1 bg-slate-100 dark:bg-slate-800 hover:bg-slate-200 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-200 text-xs rounded-lg transition font-medium">
                                        Detail
                                    </button>

                                    @if ($tx->status === 'pending')
                                        <button wire:click="syncStatus({{ $tx->id }})"
                                            class="px-3 py-1 bg-brand-50 dark:bg-brand-500/10 hover:bg-brand-100 dark:hover:bg-brand-500/20 text-brand-600 dark:text-brand-400 border border-brand-200 dark:border-brand-500/30 text-xs font-semibold rounded-lg transition"
                                            title="Cek Ulang Status ke Duitku">
                                            Sync Status
                                        </button>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="px-6 py-8 text-center text-slate-400 dark:text-slate-500">Tidak ada transaksi
                                ditemukan.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="p-4 border-t border-slate-200 dark:border-slate-800/80">
            {{ $transactions->links() }}
        </div>
    </div>

    {{-- Modal Detail Transaksi --}}
    @if ($showDetailModal && $selectedTransaction)
        <div class="fixed inset-0 bg-slate-900/50 dark:bg-slate-950/80 backdrop-blur-sm z-50 flex items-center justify-center p-4">
            <div class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-2xl shadow-2xl max-w-lg w-full p-6 relative">
                <h3 class="text-lg font-bold text-slate-900 dark:text-slate-100 mb-4">Detail Transaksi
                    #{{ $selectedTransaction->reference_code }}</h3>

                <div class="space-y-3 text-sm">
                    <div class="flex justify-between border-b border-slate-200 dark:border-slate-800 pb-2">
                        <span class="text-slate-500 dark:text-slate-400">Nama User</span>
                        <span class="font-semibold text-slate-800 dark:text-slate-200">{{ $selectedTransaction->user->name ?? '-' }}</span>
                    </div>
                    <div class="flex justify-between border-b border-slate-200 dark:border-slate-800 pb-2">
                        <span class="text-slate-500 dark:text-slate-400">Email User</span>
                        <span class="font-semibold text-slate-800 dark:text-slate-200">{{ $selectedTransaction->user->email ?? '-' }}</span>
                    </div>
                    <div class="flex justify-between border-b border-slate-200 dark:border-slate-800 pb-2">
                        <span class="text-slate-500 dark:text-slate-400">Jumlah Beans</span>
                        <span class="font-bold text-brand-600 dark:text-brand-400">+{{ number_format($selectedTransaction->amount) }} Kisa
                            Beans</span>
                    </div>
                    <div class="flex justify-between border-b border-slate-200 dark:border-slate-800 pb-2">
                        <span class="text-slate-500 dark:text-slate-400">Total Harga</span>
                        <span class="font-bold text-slate-800 dark:text-slate-200">Rp {{ number_format($selectedTransaction->gross_amount) }}</span>
                    </div>
                    <div class="flex justify-between border-b border-slate-200 dark:border-slate-800 pb-2">
                        <span class="text-slate-500 dark:text-slate-400">Status Transaksi</span>
                        <span class="font-semibold capitalize text-slate-800 dark:text-slate-200">{{ $selectedTransaction->status }}</span>
                    </div>
                    <div class="flex justify-between border-b border-slate-200 dark:border-slate-800 pb-2 gap-4">
                        <span class="text-slate-500 dark:text-slate-400 shrink-0">Keterangan</span>
                        <span class="font-semibold capitalize text-slate-800 dark:text-slate-200 text-right">{{ $selectedTransaction->description }}</span>
                    </div>
                </div>

                <div class="mt-6 flex justify-end gap-2">
                    <button wire:click="closeModal"
                        class="px-4 py-2 bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-200 text-sm font-semibold rounded-lg hover:bg-slate-200 dark:hover:bg-slate-700 transition">
                        Tutup
                    </button>
                </div>
            </div>
        </div>
    @endif
</div>
