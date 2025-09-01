<template>
    <div class="funnel-tab">
        <div class="funnel-tab-header">
            <h1>Настройка воронки</h1>
            <div class="funnel-tab-refresh">
                <span>Обновить</span
                ><img
                    src="@/assets/images/refresh.svg"
                    alt="Обновить"
                    width="28"
                    height="28"
                    @click="$router.go(0)"
                />
            </div>
        </div>

        <div class="funnel-section">
            <div class="funnel-header">
                <span class="funnel-title">Выбрать направление продаж</span>
                <p>Выберите воронку продаж, где вы работаете с заказами с сайта</p>
            </div>
            <MultiSelect
                :options="funnelStore.funnelOptions"
                placeholder="Воронка продаж"
                :value="funnelStore.state.selectedFunnel"
                @update:selected="
                    (selected) => {
                        if (selected && selected.length > 0) {
                            funnelStore.state.selectedFunnel = selected[0].value
                        }
                    }
                "
            />
        </div>

        <div class="status-mapping-section">
            <h3 class="funnel-title">Соответствие статусов</h3>

            <div class="mapping-container">
                <div class="mapping-headers">
                    <div class="system-header">Битрикс24</div>
                    <div class="mapping-divider"></div>
                    <div class="system-header">1С-Битрикс</div>
                </div>

                <div class="mapping-list">
                    <div
                        v-for="mapping in funnelStore.statusMappingOptions"
                        :key="mapping.id"
                        class="mapping-row"
                    >
                        <MultiSelect
                            :options="funnelStore.bitrix24Options"
                            placeholder="Выберите
                            статус"
                            :value="mapping.bitrix24Status"
                            @update:selected="
                                (selected) => {
                                    if (selected && selected.length > 0) {
                                        updateMapping(
                                            mapping.id,
                                            'bitrix24Status',
                                            selected[0].value,
                                        )
                                    }
                                }
                            "
                        />

                        <img
                            class="mapping-arrow"
                            src="@/assets/images/match.svg"
                            alt="Соответствует"
                            width="18"
                            height="18"
                        />

                        <MultiSelect
                            :options="funnelStore.bitrix1COptions"
                            placeholder="Выберите статус"
                            :value="mapping.bitrix1CStatus"
                            @update:selected="
                                (selected) => {
                                    if (selected && selected.length > 0) {
                                        updateMapping(
                                            mapping.id,
                                            'bitrix1CStatus',
                                            selected[0].value,
                                        )
                                    }
                                }
                            "
                        />
                    </div>
                </div>
            </div>

            <button class="add-mapping-btn" @click="addMapping">Добавить соответствие</button>

            <div class="funnel-buttons">
                <BaseButton variant="transparent" @click="$router.push({ name: 'auth' })">
                    <img class="back-btn" src="@/assets/images/arrow_left.svg" alt="left_arrow" />
                    Назад
                </BaseButton>
                <BaseButton
                    variant="gray"
                    @click="handleSave"
                    :disabled="!funnelStore.state.selectedFunnel"
                >
                    Сохранить
                </BaseButton>
                <BaseButton variant="blue" @click="$router.push({ name: 'sync' })">
                    Далее
                </BaseButton>
            </div>
        </div>
    </div>
</template>

<script setup lang="ts">
import { onMounted, watch, watchEffect } from 'vue'
import { useFunnelStore } from '@/stores'
import BaseButton from '@/components/common/BaseButton.vue'
import BaseSelect from '@/components/common/BaseSelect.vue'
import MultiSelect from '@/components/common/MultiSelect.vue'

const funnelStore = useFunnelStore()

const updateMapping = (id: number, field: 'bitrix24Status' | 'bitrix1CStatus', value: string) => {
    funnelStore.updateStatusMapping(id, field, value)
}

funnelStore.$subscribe(() => {
    if (funnelStore.statusMappingOptions.length === 0) {
        funnelStore.addStatusMapping()
        funnelStore.addStatusMapping()
    }
})

watch(
    () => funnelStore.state.selectedFunnel,
    async () => {
        await funnelStore.fetchBitrixMappings()
    },
)

watchEffect(() => {})

const addMapping = () => {
    funnelStore.addStatusMapping()
}

const removeMapping = (id: number) => {
    funnelStore.removeStatusMapping(id)
}

const handleSave = async () => {
    await funnelStore.saveFunnelSettings()
}

onMounted(async () => {
    await funnelStore.fetchFunnels()
    await funnelStore.fetchCurrentFunnel()

    if (funnelStore.statusMappingOptions.length === 0) {
        for (let i = 0; i < 4; i++) {
            funnelStore.addStatusMapping()
        }
    }
})
</script>
