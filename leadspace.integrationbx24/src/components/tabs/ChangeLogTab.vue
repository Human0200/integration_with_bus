<template>
    <div class="log-tab">
        <h1>Журнал изменений</h1>

        <div class="storage-settings">
            <div class="storage-settings-left">
                <div class="storage-title">Хранение данных:</div>
                <div class="storage-options">
                    <label>
                        <input
                            type="radio"
                            name="storage"
                            :value="3"
                            :checked="changelogStore.state.storageSettings.days === 3"
                            @change="handleStorageChange(3)"
                        />
                        3 дня
                    </label>
                    <label>
                        <input
                            type="radio"
                            name="storage"
                            :value="5"
                            :checked="changelogStore.state.storageSettings.days === 5"
                            @change="handleStorageChange(5)"
                        />
                        5 дней
                    </label>
                    <label>
                        <input
                            type="radio"
                            name="storage"
                            :value="7"
                            :checked="changelogStore.state.storageSettings.days === 7"
                            @change="handleStorageChange(7)"
                        />
                        7 дней
                    </label>
                </div>
            </div>
        </div>

        <div class="changes-table-container">
            <table class="changes-table">
                <thead>
                    <tr>
                        <th>Сущность</th>
                        <th>Кто изменил</th>
                        <th>Дата</th>
                        <th>Изменения</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="(entry, idx) in changelogStore.intervaledEntries" :key="idx">
                        <td class="td-url">
                            <a :href="'https://' + entry.entity" target="_blank">{{
                                entry.entity
                            }}</a>
                        </td>
                        <td class="td-name">{{ entry.user }}</td>
                        <td class="td-date">
                            <div class="date-time-cell">
                                <span class="date">{{ entry.date }}</span>
                                <span class="time">{{ entry.time }}</span>
                            </div>
                        </td>
                        <td
                            class="td-status"
                            :class="{
                                'td-bitrix1c': entry.from === '1c_bus',
                                'td-bitrix24': entry.from === 'bitrix24',
                            }"
                        >
                            <span v-show="entry.oldStatus">{{ entry.oldStatus }}</span>
                            <img
                                v-show="entry.oldStatus"
                                src="@/assets/images/arrow_right.svg"
                                alt="Arrow right"
                            />
                            <span>{{ entry.newStatus }}</span>
                        </td>
                    </tr>
                </tbody>
            </table>

            <div class="changes-count">
                Всего изменений:
                <span class="changes-count__num">{{
                    changelogStore.intervaledEntries.length
                }}</span>
            </div>
        </div>
    </div>
</template>

<script setup lang="ts">
import { onMounted } from 'vue'
import { useChangeLogStore } from '@/stores'
import BaseButton from '@/components/common/BaseButton.vue'

const changelogStore = useChangeLogStore()

const handleStorageChange = async (days: 3 | 5 | 7) => {
    await changelogStore.setStorageDays(days)
}

onMounted(async () => {
    await changelogStore.loadChangeLog()
})
</script>
