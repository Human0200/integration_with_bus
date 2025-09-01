<template>
    <div class="funnel-tab">
        <div class="field-mapping-section">
            <h3 class="funnel-title">Выберите поле компании</h3>

            <div class="mapping-container">
                <div class="mapping-headers">
                    <div class="system-header">Битрикс24</div>
                    <div class="mapping-divider"></div>
                    <div class="system-header">1С-Битрикс</div>
                </div>

                <div class="mapping-list">
                    <div
                        v-for="mapping in companyStore.state.fieldMappings"
                        :key="mapping.id"
                        class="mapping-row"
                    >
                        <MultiSelect
                            :options="companyStore.companyFieldOptions"
                            placeholder="Выберите поле"
                            :value="mapping.companyField"
                            @update:selected="
                                (selected) => {
                                    if (selected && selected.length > 0) {
                                        updateMapping(mapping.id, 'companyField', selected[0].value)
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
                            :options="[...syncStore.users, ...syncStore.orders]"
                            placeholder="Выберите поле"
                            :value="mapping.userField"
                            @update:selected="
                                (selected) => {
                                    if (selected && selected.length > 0) {
                                        updateMapping(mapping.id, 'userField', selected[0].value)
                                    }
                                }
                            "
                        />
                    </div>
                </div>
            </div>

            <button class="add-mapping-btn" @click="addMapping">Добавить соответствие полей</button>

            <div class="funnel-buttons">
                <BaseButton variant="transparent" @click="$router.push({ name: 'contacts' })">
                    <img class="back-btn" src="@/assets/images/arrow_left.svg" alt="left_arrow" />
                    Назад
                </BaseButton>
                <BaseButton variant="blue" @click="handleSave"> Сохранить </BaseButton>
                <BaseButton variant="blue" @click="$router.push({ name: 'log' })">
                    Далее
                </BaseButton>
            </div>
        </div>
    </div>
</template>

<script setup lang="ts">
import { onMounted } from 'vue'
import { useCompanyStore, useSyncStore } from '@/stores'
import BaseButton from '@/components/common/BaseButton.vue'
import MultiSelect from '@/components/common/MultiSelect.vue'

const companyStore = useCompanyStore()
const syncStore = useSyncStore()

const updateMapping = (id: number, field: 'companyField' | 'userField', value: string) => {
    companyStore.updateFieldMapping(id, field, value)
}

companyStore.$subscribe(() => {
    if (companyStore.state.fieldMappings.length === 0) {
        companyStore.addFieldMapping()
        companyStore.addFieldMapping()
    }
})

const addMapping = () => {
    companyStore.addFieldMapping()
}

const removeMapping = (id: number) => {
    companyStore.removeFieldMapping(id)
}

const handleSave = async () => {
    await syncStore.saveSyncSettings()
}

onMounted(async () => {
    await companyStore.fetchCompanyFields()

    if (companyStore.state.fieldMappings.length === 0) {
        for (let i = 0; i < 4; i++) {
            companyStore.addFieldMapping()
        }
    }
})
</script>
