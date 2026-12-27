<template>
  <!-- 目录：有子项即渲染为可展开的分组，支持任意层级 -->
  <el-sub-menu v-if="hasChildren" :index="'nav-' + node.id">
    <template #title>
      <el-icon v-if="node.icon"><component :is="node.icon" /></el-icon>
      <span>{{ node.name }}</span>
    </template>
    <NavMenuItem
      v-for="child in node.children"
      :key="child.id"
      :node="child"
      @navigate="$emit('navigate')"
    />
  </el-sub-menu>

  <!-- 叶子：直接指向路由 -->
  <el-menu-item v-else :index="node.path" @click="$emit('navigate')">
    <el-icon v-if="node.icon"><component :is="node.icon" /></el-icon>
    <template #title>{{ node.name }}</template>
  </el-menu-item>
</template>

<script setup>
import { computed } from 'vue'

defineOptions({ name: 'NavMenuItem' })

const props = defineProps({
  node: { type: Object, required: true }
})

defineEmits(['navigate'])

const hasChildren = computed(() => Array.isArray(props.node.children) && props.node.children.length > 0)
</script>
