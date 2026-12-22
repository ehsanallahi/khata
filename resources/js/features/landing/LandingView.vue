<script setup lang="ts">
import { computed } from 'vue';
import { t } from '@/i18n';
import { isDemo } from '@/features/auth/demo';
import { useSessionStore } from '@/features/auth/store';
import { FEATURES, ICONS, INVARIANTS, REPOSITORY_URL, STACK } from './content';

const session = useSessionStore();
const demo = isDemo();

/** Signed in: straight back to the books. Otherwise the demo, or plain sign-in. */
const primary = computed(() =>
    session.isAuthenticated
        ? { to: '/', label: t('landing.cta.open') }
        : { to: '/login', label: demo ? t('landing.cta.demo') : t('landing.cta.sign_in') },
);
</script>

<template>
    <div class="min-h-screen bg-white text-slate-900 antialiased">
        <!-- Header -->
        <header class="sticky top-0 z-20 border-b border-slate-200/80 bg-white/85 backdrop-blur">
            <nav class="mx-auto flex h-16 max-w-6xl items-center justify-between gap-4 px-4 sm:px-6" :aria-label="t('landing.nav.label')">
                <RouterLink to="/welcome" class="flex items-center gap-2 text-xl font-bold tracking-tight">
                    <span class="grid size-8 place-items-center rounded-md bg-slate-900 text-sm text-white" aria-hidden="true">K</span>
                    {{ t('app.name') }}
                </RouterLink>
                <div class="hidden items-center gap-7 text-[15px] text-slate-600 md:flex">
                    <a href="#principle" class="hover:text-slate-900">{{ t('landing.nav.principle') }}</a>
                    <a href="#features" class="hover:text-slate-900">{{ t('landing.nav.features') }}</a>
                    <a href="#stack" class="hover:text-slate-900">{{ t('landing.nav.stack') }}</a>
                    <a :href="REPOSITORY_URL" class="hover:text-slate-900" rel="noopener">{{ t('landing.nav.code') }}</a>
                </div>
                <RouterLink :to="primary.to" class="rounded-md bg-blue-700 px-3.5 py-2 text-[15px] font-semibold text-white shadow-sm hover:bg-blue-800">
                    {{ primary.label }}
                </RouterLink>
            </nav>
        </header>

        <main>
            <!-- Hero -->
            <section class="relative overflow-hidden">
                <div class="pointer-events-none absolute inset-x-0 top-0 h-[36rem] bg-gradient-to-b from-blue-50 to-white" aria-hidden="true" />
                <div class="relative mx-auto grid max-w-6xl items-center gap-12 px-4 pt-14 pb-16 sm:px-6 md:pt-20 lg:grid-cols-[1.05fr_1fr] lg:gap-16 lg:pb-24">
                    <div class="text-center lg:text-left">
                        <p class="mb-4 inline-flex items-center gap-2 rounded-full border border-blue-200 bg-white px-3 py-1 text-[13px] font-medium text-blue-800">
                            <span class="size-1.5 rounded-full bg-green-600" aria-hidden="true" />
                            {{ t('landing.hero.eyebrow') }}
                        </p>
                        <h1 class="text-4xl leading-[1.08] font-bold tracking-tight text-balance sm:text-5xl lg:text-[4rem]">
                            {{ t('landing.hero.title') }}
                        </h1>
                        <p class="mx-auto mt-5 max-w-xl text-lg leading-relaxed text-slate-600 sm:text-xl lg:mx-0">
                            {{ t('landing.hero.lead') }}
                        </p>
                        <div class="mt-8 flex flex-col items-stretch justify-center gap-3 sm:flex-row sm:items-center lg:justify-start">
                            <RouterLink :to="primary.to" class="rounded-md bg-blue-700 px-5 py-3 text-base font-semibold text-white shadow-sm hover:bg-blue-800">
                                {{ primary.label }} →
                            </RouterLink>
                            <a :href="REPOSITORY_URL" rel="noopener" class="rounded-md border border-slate-300 bg-white px-5 py-3 text-base font-semibold text-slate-800 hover:bg-slate-50">
                                {{ t('landing.cta.code') }}
                            </a>
                        </div>
                        <p v-if="demo && !session.isAuthenticated" class="mt-4 text-[13px] text-slate-500">{{ t('landing.hero.demo_note') }}</p>
                    </div>

                    <!-- The journal grid, as the app draws it -->
                    <div class="relative mx-auto w-full max-w-lg lg:max-w-none" aria-hidden="true">
                        <div class="rounded-xl border border-slate-200 bg-white p-4 shadow-[0_24px_60px_-20px_rgba(15,23,42,0.35)] sm:p-5">
                            <div class="mb-3 flex items-center justify-between">
                                <div>
                                    <div class="text-[13px] text-blue-800">{{ t('landing.demo_entry.crumb') }}</div>
                                    <div class="text-base font-semibold">{{ t('landing.demo_entry.title') }}</div>
                                </div>
                                <span class="rounded bg-green-100 px-2 py-0.5 text-xs font-medium text-green-900">{{ t('landing.demo_entry.posted') }}</span>
                            </div>
                            <table class="w-full border-collapse overflow-hidden rounded border border-slate-300 text-[13px] sm:text-sm">
                                <thead class="bg-slate-50 text-left text-slate-600">
                                    <tr class="border-b border-slate-300">
                                        <th class="px-2 py-1.5 font-medium">{{ t('landing.demo_entry.account') }}</th>
                                        <th class="w-24 px-2 py-1.5 text-right font-medium sm:w-28">{{ t('landing.demo_entry.debit') }}</th>
                                        <th class="w-24 px-2 py-1.5 text-right font-medium sm:w-28">{{ t('landing.demo_entry.credit') }}</th>
                                    </tr>
                                </thead>
                                <tbody class="tabular">
                                    <tr class="border-b border-slate-200">
                                        <td class="px-2 py-1.5">5700 · Professional fees</td>
                                        <td class="border-l border-slate-200 px-2 py-1.5 text-right">1,350.00</td>
                                        <td class="border-l border-slate-200 px-2 py-1.5" />
                                    </tr>
                                    <tr class="border-b border-slate-200">
                                        <td class="px-2 py-1.5">2110 · Accounts payable</td>
                                        <td class="border-l border-slate-200 px-2 py-1.5" />
                                        <td class="border-l border-slate-200 px-2 py-1.5 text-right">1,350.00</td>
                                    </tr>
                                </tbody>
                                <tfoot class="tabular bg-slate-50 font-medium">
                                    <tr>
                                        <td class="px-2 pt-1.5 text-slate-500">{{ t('landing.demo_entry.totals') }}</td>
                                        <td class="px-2 pt-1.5 text-right">$1,350.00</td>
                                        <td class="px-2 pt-1.5 text-right">$1,350.00</td>
                                    </tr>
                                    <tr>
                                        <td class="px-2 pb-1.5 text-slate-500">{{ t('landing.demo_entry.difference') }}</td>
                                        <td colspan="2" class="bg-green-50 px-2 pb-1.5 text-right font-bold text-green-800">{{ t('landing.demo_entry.balanced') }}</td>
                                    </tr>
                                </tfoot>
                            </table>
                        </div>
                        <div class="relative mt-3 max-w-[17rem] sm:absolute sm:top-full sm:-left-6 sm:-mt-3 rounded-lg border border-slate-200 bg-white p-3 text-[13px] shadow-lg">
                            <div class="font-semibold">{{ t('landing.demo_entry.note_title') }}</div>
                            <div class="mt-0.5 text-slate-600">{{ t('landing.demo_entry.note_body') }}</div>
                        </div>
                    </div>
                </div>
            </section>

            <!-- The principle -->
            <section id="principle" class="scroll-mt-16 bg-slate-900 text-white">
                <div class="mx-auto max-w-6xl px-4 py-16 sm:px-6 md:py-24">
                    <div class="max-w-3xl">
                        <p class="text-sm font-semibold tracking-[0.14em] text-blue-300 uppercase">{{ t('landing.principle.eyebrow') }}</p>
                        <h2 class="mt-3 text-3xl font-bold tracking-tight text-balance sm:text-4xl md:text-5xl">{{ t('landing.principle.title') }}</h2>
                        <p class="mt-5 text-lg leading-relaxed text-slate-300">{{ t('landing.principle.lead') }}</p>
                    </div>
                    <ol class="mt-12 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                        <li v-for="(rule, i) in INVARIANTS" :key="rule.title" class="rounded-xl border border-slate-700/80 bg-slate-800/50 p-5">
                            <div class="font-mono text-sm text-blue-300">0{{ i + 1 }}</div>
                            <h3 class="mt-2 text-lg font-semibold">{{ t(rule.title) }}</h3>
                            <p class="mt-2 text-[15px] leading-relaxed text-slate-300">{{ t(rule.body) }}</p>
                        </li>
                    </ol>
                </div>
            </section>

            <!-- Features -->
            <section id="features" class="scroll-mt-16">
                <div class="mx-auto max-w-6xl px-4 py-16 sm:px-6 md:py-24">
                    <div class="mx-auto max-w-2xl text-center">
                        <p class="text-sm font-semibold tracking-[0.14em] text-blue-700 uppercase">{{ t('landing.features.eyebrow') }}</p>
                        <h2 class="mt-3 text-3xl font-bold tracking-tight text-balance sm:text-4xl">{{ t('landing.features.title') }}</h2>
                    </div>
                    <ul class="mt-12 grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
                        <li v-for="feature in FEATURES" :key="feature.title" class="rounded-xl border border-slate-200 p-6 transition-shadow hover:shadow-md">
                            <span class="grid size-11 place-items-center rounded-lg bg-blue-50 text-blue-700" aria-hidden="true">
                                <svg viewBox="0 0 24 24" class="size-6" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path :d="ICONS[feature.icon]" /></svg>
                            </span>
                            <h3 class="mt-4 text-lg font-semibold">{{ t(feature.title) }}</h3>
                            <p class="mt-2 text-[15px] leading-relaxed text-slate-600">{{ t(feature.body) }}</p>
                        </li>
                    </ul>

                    <!-- Two moments from the demo -->
                    <div class="mt-16 grid items-stretch gap-6 lg:grid-cols-2">
                        <figure class="flex flex-col rounded-xl border border-slate-200 bg-slate-50 p-5 sm:p-7">
                            <figcaption>
                                <h3 class="text-xl font-semibold">{{ t('landing.moments.fx.title') }}</h3>
                                <p class="mt-1 text-[15px] text-slate-600">{{ t('landing.moments.fx.body') }}</p>
                            </figcaption>
                            <dl class="tabular mt-6 grid grid-cols-[auto_1fr] gap-x-4 rounded-lg border border-slate-300 bg-white text-[15px]" aria-hidden="true">
                                <dt class="px-4 pt-3 text-slate-600">{{ t('landing.moments.fx.amount') }}</dt>
                                <dd class="px-4 pt-3 text-right">€100.00</dd>
                                <dt class="px-4 pt-2 text-slate-600">{{ t('landing.moments.fx.bank') }}</dt>
                                <dd class="px-4 pt-2 text-right">$109.50</dd>
                                <dt class="mt-2 bg-blue-50 px-4 py-2.5 font-semibold">{{ t('landing.moments.fx.base') }}</dt>
                                <dd class="mt-2 bg-blue-50 px-4 py-2.5 text-right font-semibold">$113.86 <span class="text-xs font-normal text-slate-500">@ 1.1386</span></dd>
                            </dl>
                            <p class="mt-4 text-[15px] text-slate-600">{{ t('landing.moments.fx.note') }}</p>
                        </figure>

                        <figure class="flex flex-col rounded-xl border border-slate-200 bg-slate-50 p-5 sm:p-7">
                            <figcaption>
                                <h3 class="text-xl font-semibold">{{ t('landing.moments.recon.title') }}</h3>
                                <p class="mt-1 text-[15px] text-slate-600">{{ t('landing.moments.recon.body') }}</p>
                            </figcaption>
                            <div class="mt-6 grid grid-cols-2 gap-px overflow-hidden rounded-lg border border-slate-300 bg-slate-300 text-[13px] sm:grid-cols-4" aria-hidden="true">
                                <div class="bg-white p-3"><div class="text-slate-500">{{ t('landing.moments.recon.opening') }}</div><div class="mt-1 font-mono font-medium">$186,191.01</div></div>
                                <div class="bg-white p-3"><div class="text-slate-500">{{ t('landing.moments.recon.closing') }}</div><div class="mt-1 font-mono font-medium">$200,732.28</div></div>
                                <div class="bg-white p-3"><div class="text-slate-500">{{ t('landing.moments.recon.cleared') }}</div><div class="mt-1 font-mono font-medium">$14,541.27</div></div>
                                <div class="bg-white p-3"><div class="text-slate-500">{{ t('landing.moments.recon.difference') }}</div><div class="mt-1 font-mono font-semibold text-emerald-700">$0.00</div></div>
                            </div>
                            <ul class="mt-3 divide-y divide-slate-200 rounded-lg border border-slate-300 bg-white text-[13px]" aria-hidden="true">
                                <li v-for="line in [['2026-11-01', 'PRIME COMPONENTS', '-$2,036.11'], ['2026-11-06', 'PIONEER SCHOOLS', '$2,855.90'], ['2026-11-08', 'BERLIN OPTIK GMBH', '$119.15']]" :key="line[1]" class="flex items-center justify-between gap-3 px-3 py-2">
                                    <span class="flex min-w-0 items-center gap-2">
                                        <span class="shrink-0 rounded bg-emerald-100 px-1.5 py-0.5 text-[11px] font-medium text-emerald-800">{{ t('landing.moments.recon.matched') }}</span>
                                        <span class="truncate font-medium">{{ line[1] }}</span>
                                    </span>
                                    <span class="shrink-0 font-mono" :class="line[2]?.startsWith('-') ? 'text-red-700' : ''">{{ line[2] }}</span>
                                </li>
                            </ul>
                        </figure>
                    </div>
                </div>
            </section>

            <!-- Stack -->
            <section id="stack" class="scroll-mt-16 border-y border-slate-200 bg-slate-50">
                <div class="mx-auto grid max-w-6xl gap-10 px-4 py-16 sm:px-6 md:py-20 lg:grid-cols-[1fr_1.4fr]">
                    <div>
                        <p class="text-sm font-semibold tracking-[0.14em] text-blue-700 uppercase">{{ t('landing.stack.eyebrow') }}</p>
                        <h2 class="mt-3 text-3xl font-bold tracking-tight sm:text-4xl">{{ t('landing.stack.title') }}</h2>
                        <p class="mt-4 text-lg leading-relaxed text-slate-600">{{ t('landing.stack.lead') }}</p>
                        <dl class="mt-8 grid grid-cols-3 gap-4">
                            <div><dt class="text-[13px] text-slate-500">{{ t('landing.stack.tests_label') }}</dt><dd class="text-2xl font-bold sm:text-3xl">500+</dd></div>
                            <div><dt class="text-[13px] text-slate-500">{{ t('landing.stack.phpstan_label') }}</dt><dd class="text-2xl font-bold sm:text-3xl">{{ t('landing.stack.phpstan_value') }}</dd></div>
                            <div><dt class="text-[13px] text-slate-500">{{ t('landing.stack.triggers_label') }}</dt><dd class="text-2xl font-bold sm:text-3xl">29</dd></div>
                        </dl>
                    </div>
                    <div class="grid gap-4 sm:grid-cols-3 lg:grid-cols-1 xl:grid-cols-3">
                        <div v-for="group in STACK" :key="group.group" class="rounded-xl border border-slate-200 bg-white p-5">
                            <h3 class="font-semibold">{{ t(group.group) }}</h3>
                            <ul class="mt-3 flex flex-wrap gap-2">
                                <li v-for="item in group.items" :key="item" class="rounded-md bg-slate-100 px-2.5 py-1 text-[13px] font-medium text-slate-700">{{ item }}</li>
                            </ul>
                        </div>
                    </div>
                </div>
            </section>

            <!-- Final call -->
            <section class="mx-auto max-w-6xl px-4 py-16 sm:px-6 md:py-24">
                <div class="rounded-2xl bg-gradient-to-br from-slate-900 to-blue-900 px-6 py-12 text-center text-white sm:px-12 sm:py-16">
                    <h2 class="text-3xl font-bold tracking-tight text-balance sm:text-4xl">{{ t('landing.final.title') }}</h2>
                    <p class="mx-auto mt-4 max-w-xl text-lg text-blue-100">{{ demo ? t('landing.final.demo_body') : t('landing.final.body') }}</p>
                    <div class="mt-8 flex flex-col items-stretch justify-center gap-3 sm:flex-row sm:items-center">
                        <RouterLink :to="primary.to" class="rounded-md bg-white px-5 py-3 text-base font-semibold text-slate-900 hover:bg-blue-50">{{ primary.label }} →</RouterLink>
                        <a :href="REPOSITORY_URL" rel="noopener" class="rounded-md border border-white/30 px-5 py-3 text-base font-semibold text-white hover:bg-white/10">{{ t('landing.cta.code') }}</a>
                    </div>
                </div>
            </section>
        </main>

        <footer class="border-t border-slate-200">
            <div class="mx-auto flex max-w-6xl flex-col items-center justify-between gap-3 px-4 py-8 text-[13px] text-slate-500 sm:flex-row sm:px-6">
                <span>{{ t('landing.footer.tagline') }}</span>
                <a :href="REPOSITORY_URL" rel="noopener" class="hover:text-slate-800">{{ t('landing.footer.source') }}</a>
            </div>
        </footer>
    </div>
</template>
