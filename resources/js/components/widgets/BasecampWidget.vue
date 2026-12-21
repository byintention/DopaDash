<template>
  <div class="widget-basecamp">
    <div v-if="mode !== 'settings'">
      <!-- Skeleton Loader -->
      <div v-if="isLoading && !hasInitialData" class="skeleton-loader">
        <div class="skeleton-item" v-for="n in 3" :key="n">
          <div class="skeleton-line"></div>
          <div class="skeleton-line skeleton-meta"></div>
        </div>
      </div>
      
      <!-- Actual Content -->
      <div v-else>
        <!-- Not Connected -->
        <div v-if="!widgetData.connected" class="empty-state">
          <p class="message-negative">Not connected to Basecamp.</p>
          <a 
            :href="widgetData.auth_url || '/oauth/basecamp/authorize'" 
            class="primary connect-action"
            role="button"
          >
            Connect Basecamp
          </a>
        </div>
        
        <!-- Connected -->
        <div v-else>
          
          
          <!-- Accounts -->
          <div v-if="groupedAccounts.length > 0">
            <nav
              v-if="groupedAccounts.length > 1"
              class="account-tabs"
              role="tablist"
              aria-label="Accounts"
            >
              <button
                v-for="account in groupedAccounts"
                :key="account.id"
                type="button"
                class="account-tab"
                :class="{ active: account.id === activeAccountId }"
                role="tab"
                :aria-selected="account.id === activeAccountId"
                @click="activeAccountId = account.id"
              >
                {{ account.name }}
              </button>
            </nav>

            <section v-if="activeAccount" class="account-container">
              <header class="account-header">
                <h4>{{ activeAccount.name }}</h4>
              </header>

              <section v-if="projectsWithTodos.length > 0" class="projects-section">
               
                <ul class="projects-list">
                  <li
                    v-for="project in projectsWithTodos"
                    :key="project.id"
                    class="project-item"
                  >
                    <div class="project-content">
                      <div class="project-info">
                        <h5 class="project-name">{{ project.name }}</h5>
                        <p v-if="project.description" class="project-description">{{ project.description }}</p>
                      </div>
                      <a
                        class="project-link"
                        :href="project.url || project.href"
                        target="_blank"
                        rel="noopener noreferrer"
                      >
                        Open
                      </a>
                    </div>

                    <div
                      v-if="activeAccount.projectTodos[project.id] && activeAccount.projectTodos[project.id].length > 0"
                      class="project-todos"
                    >
                      <div
                        v-for="listGroup in activeAccount.projectTodos[project.id]"
                        :key="listGroup.name"
                        class="todo-list-group"
                      >
                        <h6 class="todo-list-heading">{{ listGroup.name }}</h6>
                        <ul class="todo-list-items">
                          <li
                            v-for="todo in listGroup.items"
                            :key="todo.id"
                            class="todo-item"
                          >
                            <div class="todo-content">
                              <div class="todo-info">
                                <div class="todo-text">{{ todo.content }}</div>
                                <div v-if="todo.due_on" class="todo-meta">
                                  <mark class="todo-due">{{ todo.due_on }}</mark>
                                </div>
                              </div>
                            </div>
                          </li>
                        </ul>
                      </div>
                    </div>
                    <p v-else class="section-label">No open todos</p>
                  </li>
                </ul>
              </section>

              <div
                v-if="(!activeAccount.projects || activeAccount.projects.length === 0) && (!activeAccount.todos || activeAccount.todos.length === 0)"
                class="empty-state"
              >
                No projects or todos in this account.
              </div>
            </section>
          </div>
          
          <div v-else class="empty-state">
            No accounts found.
          </div>
        </div>
      </div>
    </div>
    
    <!-- Settings Mode -->
    <div v-if="mode === 'settings'" class="widgetSettings">
      <h4>Settings</h4>
      <p class="hint">
        Basecamp connection is managed through OAuth.
      </p>

      <p v-if="widgetData.identity" class="identity message-info small-text">
            <strong>Connected as:</strong> {{ widgetData.identity.name || widgetData.identity.email }}
          </p>

        <a v-if="!widgetData.connected" :href="widgetData.auth_url || '/oauth/basecamp/authorize'">
          Connect your account
        </a>
      
    </div>
  </div>
</template>

<script setup>
import { ref, computed, onMounted, watch } from 'vue'
import { useApi } from '@/composables/useApi'

const props = defineProps({
  widgetData: {
    type: Object,
    default: () => ({})
  },
  mode: {
    type: String,
    default: 'main'
  }
})

const emit = defineEmits(['update-data'])

const { api } = useApi()
const isLoading = ref(false)
const activeAccountId = ref(null)

const hasInitialData = computed(() => {
  return props.widgetData && (props.widgetData.connected !== undefined || props.widgetData.accounts)
})

const groupedAccounts = computed(() => {
  const accounts = Array.isArray(props.widgetData?.accounts) ? props.widgetData.accounts : []
  return accounts.map((account) => {
    const projects = Array.isArray(account.projects) ? account.projects : []
    const todos = Array.isArray(account.todos) ? account.todos : []
    const projectTodos = {}

    projects.forEach((project) => {
      projectTodos[project.id] = {}
    })

    todos.forEach((todo) => {
      const projectId = todo.project_id
      if (!projectId) return
      if (!projectTodos[projectId]) projectTodos[projectId] = {}
      const listName = (todo.list || 'Todos').trim() || 'Todos'
      if (!projectTodos[projectId][listName]) projectTodos[projectId][listName] = []
      projectTodos[projectId][listName].push(todo)
    })

    const normalizedProjectTodos = {}
    Object.keys(projectTodos).forEach((projectId) => {
      const lists = projectTodos[projectId]
      normalizedProjectTodos[projectId] = Object.keys(lists).map((listName) => ({
        name: listName,
        items: lists[listName]
      }))
    })

    return {
      ...account,
      projectTodos: normalizedProjectTodos
    }
  })
})

const activeAccount = computed(() => {
  if (groupedAccounts.value.length === 0) return null
  return groupedAccounts.value.find((account) => account.id === activeAccountId.value) || groupedAccounts.value[0]
})

const projectsWithTodos = computed(() => {
  if (!activeAccount.value || !activeAccount.value.projects) return []
  return activeAccount.value.projects.filter(project => {
    const todos = activeAccount.value.projectTodos[project.id]
    return todos && todos.length > 0 && todos.some(listGroup => listGroup.items && listGroup.items.length > 0)
  })
})

watch(
  groupedAccounts,
  (accounts) => {
    if (!accounts.length) {
      activeAccountId.value = null
      return
    }
    if (!accounts.find((account) => account.id === activeAccountId.value)) {
      activeAccountId.value = accounts[0].id
    }
  },
  { immediate: true }
)

onMounted(async () => {
  if (!hasInitialData.value) {
    isLoading.value = true
    try {
      const { data } = await api.get('/services/widgets/basecamp')
      const widgetKey = Object.keys(data).find(k => k.startsWith('widget-'))
      if (widgetKey && data[widgetKey]) {
        emit('update-data', data[widgetKey])
      }
    } catch (error) {
      console.error('Failed to load Basecamp widget data:', error)
    } finally {
      isLoading.value = false
    }
  }
})
</script>
