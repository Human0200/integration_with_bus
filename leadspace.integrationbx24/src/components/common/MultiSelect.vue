<template>
    <Multiselect
        v-model="selected"
        :options="props.options"
        :multiple="true"
        :placeholder="props.placeholder"
        :max="1"
        :limit="1"
        searchable
        open-direction="bottom"
        track-by="value"
        label="label"
        :show-labels="false"
    >
        <template #maxElements>
            <span>Нельзя выбрать больше одного элемента</span>
        </template>
        <template #noResult>
            <span>Значение не найдено</span>
        </template>
        <template #noOptions>
            <span>Список пуст</span>
        </template>
        <template #tag="{ option, remove }">
            <span class="multiselect__tag">
                <span v-if="option.label.length > 20">{{ option.label.slice(0, 20) }}...</span>
                <span v-else>{{ option.label }}</span>
                <span @click="remove(option)">
                    <img
                        src="@/assets/images/delete_btn_rounded.svg"
                        width="24"
                        height="24"
                        style="margin-top: -5px; margin-right: 5px"
                    />
                </span>
            </span>
        </template>
        <template #caret>
            <img src="@/assets/images/expand_down.svg" alt="" class="multiselect__caret" />
        </template>
    </Multiselect>
</template>

<script setup lang="ts">
import { onMounted, watchEffect } from 'vue'
import Multiselect from 'vue-multiselect'

interface Option {
    value: string
    label: string
}

watchEffect(
    () => {
        selected.value = props.options.filter((opt) => opt.value === props.value)
    },
    { flush: 'post' },
)

interface Props {
    options: Option[]
    value: string
    placeholder: string
}

const props = defineProps<Props>()

const selected = defineModel<Option[]>('selected')
</script>
