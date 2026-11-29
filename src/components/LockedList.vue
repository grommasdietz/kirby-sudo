<template>
  <k-items
    class="k-sudo-locked-list"
    :aria-label="$t('grommasdietz.sudo.locked')"
    :items="[{ text: '—', image: { icon: 'lock' } }]"
    :link="false"
    layout="list"
  />
</template>
