<script setup lang="ts">
import { Button } from '@/components/ui/button';
import VoteLayout from '@/layouts/VoteLayout.vue';
import { Head, router } from '@inertiajs/vue3';
import { computed } from 'vue';

interface Choice {
    event: string;
    number: string;
    candidate: string;
    blankBox: boolean;
}

interface Proof {
    votesBefore: number;
    votesAfter: number;
    ballotsBefore: number;
    ballotsAfter: number;
    statusBefore: string;
    statusAfter: string;
}

const props = defineProps<{
    voter: { name: string; nim: string | null };
    result: {
        accepted?: boolean;
        rejection?: string | null;
        choices?: Choice[];
        liveBlockers?: string[];
        proof?: Proof;
    };
    retryUrl: string;
    reportUrl: string;
}>();

/** The whole point of the feature: the row counts have to be unchanged. */
const nothingStored = computed(
    () =>
        !!props.result.proof &&
        props.result.proof.votesBefore === props.result.proof.votesAfter &&
        props.result.proof.ballotsBefore === props.result.proof.ballotsAfter,
);

const hasResult = computed(() => props.result.proof !== undefined);

/** The report lives in the Filament panel, which Inertia does not route. */
const openReport = (): void => {
    window.location.href = props.reportUrl;
};
</script>

<template>
    <Head title="Hasil Simulasi" />
    <VoteLayout>
        <div v-if="!hasResult" class="py-20 text-center">
            <h2 class="font-unbounded text-2xl font-extrabold text-slate-800">Hasil simulasi sudah kedaluwarsa</h2>
            <p class="mt-2 text-gray-500">Hasil hanya ditampilkan sekali. Jalankan simulasinya lagi untuk melihatnya.</p>
            <Button class="mt-6 rounded-none" font="unbounded" @click="router.get(props.retryUrl)">ULANGI SIMULASI</Button>
        </div>

        <div v-else class="pb-20">
            <header class="mb-8">
                <p class="font-unbounded text-xs font-extrabold tracking-widest text-[#11114E] opacity-60">HASIL SIMULASI</p>
                <h2 class="mt-2 font-unbounded text-4xl font-extrabold tracking-tight text-slate-800 sm:text-5xl">
                    {{ props.result.accepted ? 'Surat suara diterima' : 'Surat suara ditolak' }}
                </h2>
                <p class="mt-3 text-gray-500">
                    Simulasi untuk <span class="font-semibold text-[#11114E]">{{ props.voter.name }}</span>
                    <span v-if="props.voter.nim"> ({{ props.voter.nim }})</span>.
                </p>
            </header>

            <div
                class="mb-8 border-l-4 px-5 py-4"
                :class="props.result.accepted ? 'border-[#0246fe] bg-[#0246fe]/5' : 'border-red-500 bg-red-50'"
            >
                <p class="text-sm text-[#11114E]">
                    <template v-if="props.result.accepted">
                        Seluruh pemeriksaan jalur asli dilewati: bentuk surat suara benar, kandidatnya terdaftar di pemilihan
                        masing-masing, dan baris suaranya berhasil ditulis. Setelah itu transaksinya dibatalkan.
                    </template>
                    <template v-else>{{ props.result.rejection }}</template>
                </p>
            </div>

            <section class="mb-10">
                <h3 class="font-unbounded text-lg font-extrabold text-[#11114E]">Pilihan yang dikirim</h3>
                <ul class="mt-4 flex flex-col gap-2">
                    <li
                        v-for="(choice, index) in props.result.choices"
                        :key="index"
                        class="flex items-center justify-between gap-4 bg-[#F5F5FA] px-4 py-3"
                    >
                        <span class="text-sm font-semibold text-[#11114E]">{{ choice.event }}</span>
                        <span class="flex items-center gap-3 text-right">
                            <span class="font-unbounded text-lg font-bold text-blue">{{ choice.number }}</span>
                            <span class="text-xs font-semibold text-[#11114E]">
                                {{ choice.candidate }}
                                <span v-if="choice.blankBox" class="opacity-60">(kotak kosong)</span>
                            </span>
                        </span>
                    </li>
                </ul>
            </section>

            <section class="mb-10">
                <h3 class="font-unbounded text-lg font-extrabold text-[#11114E]">Bukti tidak ada data tersimpan</h3>
                <p class="mt-2 text-sm text-gray-500">Dihitung langsung dari database, sebelum dan sesudah simulasi dijalankan.</p>

                <div class="mt-4 overflow-x-auto">
                    <table class="w-full min-w-[32rem] border-collapse text-sm">
                        <thead>
                            <tr class="border-b-2 border-[#11114E]/10 text-left font-unbounded text-xs tracking-wider text-[#11114E] opacity-60">
                                <th class="py-2 pr-4">YANG DIPERIKSA</th>
                                <th class="py-2 pr-4">SEBELUM</th>
                                <th class="py-2">SESUDAH</th>
                            </tr>
                        </thead>
                        <tbody class="text-[#11114E]">
                            <tr class="border-b border-[#11114E]/10">
                                <td class="py-3 pr-4">Jumlah baris suara</td>
                                <td class="py-3 pr-4 font-semibold">{{ props.result.proof?.votesBefore }}</td>
                                <td class="py-3 font-semibold">{{ props.result.proof?.votesAfter }}</td>
                            </tr>
                            <tr class="border-b border-[#11114E]/10">
                                <td class="py-3 pr-4">Jumlah surat suara</td>
                                <td class="py-3 pr-4 font-semibold">{{ props.result.proof?.ballotsBefore }}</td>
                                <td class="py-3 font-semibold">{{ props.result.proof?.ballotsAfter }}</td>
                            </tr>
                            <tr>
                                <td class="py-3 pr-4">Status surat suara mahasiswa ini</td>
                                <td class="py-3 pr-4 font-semibold">{{ props.result.proof?.statusBefore }}</td>
                                <td class="py-3 font-semibold">{{ props.result.proof?.statusAfter }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <p
                    class="mt-4 font-unbounded text-sm font-bold"
                    :class="nothingStored ? 'text-[#0246fe]' : 'text-red-600'"
                >
                    {{ nothingStored ? '✓ Tidak ada baris yang bertambah. Perhitungan suara tidak tersentuh.' : '⚠ Jumlah baris berubah — laporkan ini ke pengembang.' }}
                </p>
            </section>

            <section v-if="props.result.liveBlockers?.length" class="mb-10">
                <h3 class="font-unbounded text-lg font-extrabold text-[#11114E]">Di sistem nyata, mahasiswa ini belum bisa mencoblos</h3>
                <ul class="mt-3 flex list-disc flex-col gap-1 pl-5 text-sm text-gray-600">
                    <li v-for="(reason, index) in props.result.liveBlockers" :key="index">{{ reason }}</li>
                </ul>
            </section>

            <div class="flex flex-wrap gap-3">
                <Button class="rounded-none" font="unbounded" @click="router.get(props.retryUrl)">ULANGI SIMULASI</Button>
                <Button variant="outline" class="rounded-none" font="unbounded" @click="openReport">KEMBALI KE LAPORAN</Button>
            </div>
        </div>
    </VoteLayout>
</template>
