<script setup lang="ts">
import GuideContent from '@/components/sections/guide/GuideContent.vue';
import GuideRules from '@/components/sections/guide/GuideRules.vue';
import VoteLayout from '@/layouts/VoteLayout.vue';
</script>

<template>
    <VoteLayout>
        <GuideContent>
            <GuideRules />
        </GuideContent>
    </VoteLayout>
</template>

<style scoped></style>
