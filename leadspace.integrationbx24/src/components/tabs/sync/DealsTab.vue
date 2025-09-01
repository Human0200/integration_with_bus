<template>
    <div class="funnel-tab">
        <div class="funnel-section">
            <div class="funnel-header">
                <h3 class="funnel-title">Название сделки</h3>
            </div>
            <BaseInput
                v-model:model="dealStore.state.dealName"
                placeholder="Название сделки"
                class="url-input"
            />
        </div>

        <div class="field-mapping-section">
            <h3 class="funnel-title">Вставьте поле сделки</h3>

            <div class="mapping-container">
                <div class="mapping-headers">
                    <div class="system-header">Битрикс24</div>
                    <div class="mapping-divider"></div>
                    <div class="system-header">1С-Битрикс</div>
                </div>

                <div class="mapping-list">
                    <div
                        v-for="mapping in dealStore.state.fieldMappings"
                        :key="mapping.id"
                        class="mapping-row"
                    >
                        <MultiSelect
                            :options="dealStore.dealFieldOptions"
                            placeholder="Выберите поле"
                            :value="mapping.dealField"
                            @update:selected="
                                (selected) => {
                                    if (selected && selected.length > 0) {
                                        updateMapping(mapping.id, 'dealField', selected[0].value)
                                    }
                                }
                            "
                        />

                        <img
                            class="mapping-arrow"
                            src="@/assets/images/match.png"
                            alt="Соответствует"
                        />

                        <MultiSelect
                            :options="syncStore.orders"
                            placeholder="Выберите поле"
                            :value="mapping.orderField"
                            @update:selected="
                                (selected) => {
                                    if (selected && selected.length > 0) {
                                        updateMapping(mapping.id, 'orderField', selected[0].value)
                                    }
                                }
                            "
                        />
                    </div>
                </div>
            </div>

            <button class="add-mapping-btn" @click="addMapping">Добавить соответствие полей</button>

            <div class="funnel-buttons">
                <BaseButton variant="transparent" @click="$router.push({ name: 'funnel' })">
                    <img class="back-btn" src="@/assets/images/arrow_left.svg" alt="left_arrow" />
                    Назад
                </BaseButton>
                <BaseButton variant="gray" @click="handleSave"> Сохранить </BaseButton>
                <BaseButton variant="blue" @click="$router.push({ name: 'contacts' })">
                    Далее
                </BaseButton>
            </div>
        </div>
    </div>
</template>

<script setup lang="ts">
import { onMounted, watchEffect } from 'vue'
import { useDealStore, useSyncStore } from '@/stores'
import BaseButton from '@/components/common/BaseButton.vue'
import MultiSelect from '@/components/common/MultiSelect.vue'
import BaseInput from '@/components/common/BaseInput.vue'

const syncStore = useSyncStore()
const dealStore = useDealStore()

const updateMapping = (id: number, field: 'dealField' | 'orderField', value: string) => {
    dealStore.updateFieldMapping(id, field, value)
}

dealStore.$subscribe(() => {
    if (dealStore.state.fieldMappings.length === 0) {
        dealStore.addFieldMapping()
        dealStore.addFieldMapping()
    }
})

const addMapping = () => {
    dealStore.addFieldMapping()
}

const removeMapping = (id: number) => {
    dealStore.removeFieldMapping(id)
}

const handleSave = async () => {
    await syncStore.saveSyncSettings()
}

onMounted(async () => {
    await dealStore.fetchDealFields()

    if (dealStore.state.fieldMappings.length === 0) {
        for (let i = 0; i < 4; i++) {
            dealStore.addFieldMapping()
        }
    }
})
</script>
