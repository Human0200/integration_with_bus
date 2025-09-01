<template>
    <div class="main-view">
        <div class="container">
            <div class="left-column">
                <nav class="tabs">
                    <RouterLink
                        v-for="tab in tabs"
                        :key="tab.path"
                        :class="['tab', { active: $route.path.startsWith('/' + tab.path) }]"
                        :to="{ name: tab.path }"
                    >
                        {{ tab.name }}
                    </RouterLink>
                </nav>

                <div class="tab-content-wrapper">
                    <RouterView />
                </div>

                <AppFooter v-show="$route.name !== 'log'" />
            </div>

            <RightColumn v-show="$route.name !== 'log'" />
        </div>
    </div>
</template>

<script setup lang="ts">
import { ref } from 'vue'
import AppFooter from '@/components/layout/AppFooter.vue'
import RightColumn from '@/components/layout/RightColumn.vue'

interface Tab {
    path: string
    name: string
}

const tabs = ref<Tab[]>([
    { path: 'auth', name: 'Авторизация' },
    { path: 'funnel', name: 'Настройка воронки' },
    { path: 'sync', name: 'Синхронизация полей' },
    { path: 'log', name: 'Журнал изменений' },
])
</script>
