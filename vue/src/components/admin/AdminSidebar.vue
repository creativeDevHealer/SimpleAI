<template>
  <aside class="sb" dir="rtl">

    <!-- Brand -->
    <div class="sb-brand">
      <!-- Placeholder monogram until the client supplies the inspectoAI logo -->
      <div class="sb-logo">iA</div>
      <div>
        <div class="sb-name">inspectoAI</div>
        <div class="sb-sub">לוח ניהול</div>
      </div>
    </div>

    <!-- Navigation -->
    <nav class="sb-nav">
      <template v-for="group in navGroups" :key="group.label">
        <span class="sb-group">{{ group.label }}</span>
        <a
          v-for="item in group.items"
          :key="item.to"
          :href="item.to"
          class="sb-item"
          :class="{ 'sb-item--on': isOn(item) }"
          @click.prevent="go(item.to)"
        >
          <span v-if="isOn(item)" class="sb-indicator" />
          <span class="sb-icon" :class="`ic-${item.color}`">
            <v-icon size="15">{{ item.icon }}</v-icon>
          </span>
          <span class="sb-label">{{ item.title }}</span>
          <span v-if="item.badge" class="sb-badge">{{ item.badge }}</span>
        </a>
      </template>
    </nav>

    <!-- Footer -->
    <div class="sb-footer">
      <a href="/" class="sb-back">
        <v-icon size="13">mdi-arrow-left</v-icon>
        חזרה לאפליקציה
      </a>
    </div>

  </aside>
</template>

<script setup>
import { useRoute, useRouter } from 'vue-router'

const emit  = defineEmits(['close'])
const route  = useRoute()
const router = useRouter()

const go = (to) => { router.push(to); emit('close') }

const isOn = (item) =>
  item.exact
    ? route.path === item.to
    : route.path === item.to || route.path.startsWith(item.to + '/')

const navGroups = [
  {
    label: 'כללי',
    items: [
      { title: 'דשבורד',       to: '/admin',              exact: true, icon: 'mdi-view-dashboard-outline',         color: 'violet'  },
      { title: 'משתמשים',      to: '/admin/users',                      icon: 'mdi-account-group-outline',          color: 'blue'    },
      { title: 'ארגונים',       to: '/admin/organizations',              icon: 'mdi-domain',                         color: 'teal'    },
    ],
  },
  {
    label: 'כספים',
    items: [
      { title: 'תוכניות מנוי', to: '/admin/plans',                      icon: 'mdi-layers-outline',                 color: 'emerald' },
      { title: 'מנויים',       to: '/admin/subscriptions',              icon: 'mdi-credit-card-outline',            color: 'purple'  },
      { title: 'קופונים',      to: '/admin/coupons',                    icon: 'mdi-ticket-percent-outline',         color: 'amber'   },
    ],
  },
  {
    label: 'תוכן',
    items: [
      { title: 'קטגוריות',     to: '/admin/categories',                 icon: 'mdi-shape-outline',                  color: 'teal'    },
      { title: 'אזורים',       to: '/admin/areas',                      icon: 'mdi-map-marker-outline',             color: 'cyan'    },
      { title: 'תקנים',        to: '/admin/standards',                  icon: 'mdi-book-open-page-variant-outline', color: 'indigo'  },
      { title: 'תגיות',        to: '/admin/tags',                       icon: 'mdi-tag-multiple-outline',           color: 'pink'    },
      { title: 'תמחור הצעות',  to: '/admin/quote-pricing',              icon: 'mdi-calculator-variant-outline',     color: 'amber'   },
    ],
  },
  {
    label: 'מערכת',
    items: [
      { title: 'הגדרות',       to: '/admin/settings',                   icon: 'mdi-cog-outline',                    color: 'slate'   },
    ],
  },
]
</script>

<style scoped>
/* ─── Shell ─────────────────────────────────────── */
.sb {
  width: 256px; flex-shrink: 0; height: 100vh;
  background: #0f172a;
  display: flex; flex-direction: column; position: sticky; top: 0;
  overflow-y: auto; overflow-x: hidden;
  border-left: 1px solid rgba(255,255,255,.04);
}
.sb::-webkit-scrollbar { width: 4px; }
.sb::-webkit-scrollbar-thumb { background: rgba(255,255,255,.08); border-radius: 4px; }

/* ─── Brand ──────────────────────────────────────── */
.sb-brand {
  display: flex; align-items: center; gap: 11px;
  padding: 22px 18px 18px; flex-shrink: 0;
  border-bottom: 1px solid rgba(255,255,255,.06);
}
.sb-logo {
  width: 36px; height: 36px; border-radius: 10px; flex-shrink: 0;
  background: linear-gradient(135deg,#6366f1,#8b5cf6);
  display: flex; align-items: center; justify-content: center;
  font-size: 12px; font-weight: 900; color: #fff; letter-spacing: -.5px;
  box-shadow: 0 4px 14px rgba(99,102,241,.45);
}
.sb-name { font-size: 14px; font-weight: 700; color: #f1f5f9; line-height: 1; }
.sb-sub  { font-size: 10px; color: #475569; margin-top: 2px; }

/* ─── Nav ────────────────────────────────────────── */
.sb-nav { flex: 1; padding: 16px 10px 10px; display: flex; flex-direction: column; gap: 2px; }
.sb-group {
  display: block; font-size: 9.5px; font-weight: 700; color: #334155;
  text-transform: uppercase; letter-spacing: 1.2px;
  padding: 0 8px; margin: 14px 0 5px;
}
.sb-group:first-child { margin-top: 2px; }

.sb-item {
  display: flex; align-items: center; gap: 9px;
  padding: 8px 8px; border-radius: 9px;
  color: #64748b; font-size: 13px; font-weight: 500;
  text-decoration: none; position: relative;
  transition: background .12s, color .12s; cursor: pointer;
}
.sb-item:hover { background: rgba(255,255,255,.05); color: #cbd5e1; }
.sb-item--on  { background: rgba(99,102,241,.15); color: #a5b4fc; }
.sb-item--on:hover { background: rgba(99,102,241,.22); }

.sb-indicator {
  position: absolute; left: 0; top: 7px; bottom: 7px;
  width: 3px; border-radius: 0 3px 3px 0;
  background: #6366f1; box-shadow: 0 0 8px rgba(99,102,241,.7);
}

.sb-icon {
  width: 29px; height: 29px; border-radius: 8px; flex-shrink: 0;
  display: flex; align-items: center; justify-content: center;
}
.ic-violet  { background:rgba(139,92,246,.18); color:#a78bfa; }
.ic-blue    { background:rgba(59,130,246,.18);  color:#60a5fa; }
.ic-emerald { background:rgba(16,185,129,.18);  color:#34d399; }
.ic-purple  { background:rgba(168,85,247,.18);  color:#c084fc; }
.ic-amber   { background:rgba(245,158,11,.18);  color:#fbbf24; }
.ic-teal    { background:rgba(20,184,166,.18);  color:#2dd4bf; }
.ic-cyan    { background:rgba(6,182,212,.18);   color:#22d3ee; }
.ic-indigo  { background:rgba(99,102,241,.18);  color:#818cf8; }
.ic-pink    { background:rgba(236,72,153,.18);  color:#f472b6; }
.ic-slate   { background:rgba(100,116,139,.18); color:#94a3b8; }
.sb-item--on .sb-icon { filter: brightness(1.2); }

.sb-label  { flex: 1; }
.sb-badge  {
  background:#ef4444; color:#fff; border-radius:10px;
  font-size:10px; font-weight:700; padding:1px 7px;
}

/* ─── Footer ─────────────────────────────────────── */
.sb-footer { padding: 14px 18px; border-top: 1px solid rgba(255,255,255,.06); flex-shrink: 0; }
.sb-back {
  display: flex; align-items: center; gap: 6px;
  font-size: 12px; color: #475569; text-decoration: none;
  transition: color .12s;
}
.sb-back:hover { color: #94a3b8; }

/* ─── Mobile ─────────────────────────────────────── */
@media (max-width: 1023px) {
  .sb { position: fixed; right: 0; top: 0; width: 280px; max-width: 82vw; z-index: 1001; box-shadow: -8px 0 40px rgba(0,0,0,.55); }
}
</style>