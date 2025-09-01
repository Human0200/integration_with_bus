import { defineStore } from 'pinia'
import { computed, ref } from 'vue'
import type { LogState, LogEntry } from '../types/changelog'
import { ajax } from '@/utils/utils'

export const useChangeLogStore = defineStore('changelog', () => {
    const state = ref<LogState>({
        entries: [],
        storageSettings: {
            days: 3,
        },
        totalChanges: 4,
    })

    const intervaledEntries = computed(() =>
        state.value.entries.filter((entry) => entry.interval <= state.value.storageSettings.days),
    )

    const setStorageDays = async (days: 3 | 5 | 7) => {
        state.value.storageSettings.days = days
    }

    const loadChangeLog = async () => {
        const response = await ajax({
            url: '/bitrix/admin/html/api.php',
            data: {
                action: 'getLogs',
            },
            method: 'POST',
            dataType: 'json',
        })

        try {
            if (response.success) {
                state.value.entries = response.data
            }
        } catch (error) {
        } finally {
        }
    }

    return {
        state,
        intervaledEntries,
        setStorageDays,
        loadChangeLog,
    }
})
