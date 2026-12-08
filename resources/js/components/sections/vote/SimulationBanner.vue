<script setup lang="ts">
defineProps<{
    voter: { name: string; nim: string | null };
    /** What would have turned this student away on the live endpoint. */
    blockedBy?: string[];
    reportUrl?: string;
}>();
</script>

<template>
    <div class="mb-8 border-2 border-dashed border-[#11114E] bg-[#DFFF00]/30 px-5 py-4">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
            <div>
                <p class="font-unbounded text-xs font-extrabold tracking-widest text-[#11114E]">MODE SIMULASI — TIDAK ADA DATA TERSIMPAN</p>
                <p class="mt-2 text-sm text-[#11114E]">
                    Ini surat suara milik
                    <span class="font-bold">{{ voter.name }}</span>
                    <span v-if="voter.nim" class="opacity-70"> ({{ voter.nim }})</span>. Suaranya tetap bisa dikirim, lalu dibatalkan
                    sebelum tersimpan.
                </p>
            </div>
            <a
                v-if="reportUrl"
                :href="reportUrl"
                class="shrink-0 font-unbounded text-xs font-bold text-[#11114E] underline underline-offset-4"
            >
                KEMBALI KE LAPORAN
            </a>
        </div>

        <div v-if="blockedBy?.length" class="mt-4 border-t border-[#11114E]/20 pt-3">
            <p class="font-unbounded text-[0.65rem] font-bold tracking-widest text-[#11114E] opacity-70">
                DI SISTEM NYATA, MAHASISWA INI BELUM BISA MENCOBLOS:
            </p>
            <ul class="mt-2 flex list-disc flex-col gap-1 pl-5 text-sm text-[#11114E]">
                <li v-for="(reason, index) in blockedBy" :key="index">{{ reason }}</li>
            </ul>
        </div>
    </div>
</template>
