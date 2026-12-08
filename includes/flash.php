<?php
declare(strict_types=1);

$flash = get_flash();
if ($flash):
    $styles = [
        'success' => ['bg' => 'bg-emerald-50 border-emerald-300 text-emerald-900', 'icon' => 'check_circle', 'iconColor' => 'text-primary'],
        'error'   => ['bg' => 'bg-error-container/60 border-error/40 text-on-error-container', 'icon' => 'error', 'iconColor' => 'text-error'],
        'warning' => ['bg' => 'bg-tertiary-fixed/60 border-tertiary/40 text-on-tertiary-fixed', 'icon' => 'warning', 'iconColor' => 'text-tertiary'],
        'info'    => ['bg' => 'bg-secondary-fixed/60 border-secondary/30 text-on-secondary-fixed', 'icon' => 'info', 'iconColor' => 'text-secondary'],
    ];
    $s = $styles[$flash['type']] ?? $styles['info'];
?>
<div id="flash-alert" class="rounded-xl border px-space-lg py-space-md flex items-start justify-between gap-space-md shadow-xs <?= $s['bg'] ?>">
  <div class="flex items-start gap-space-sm">
    <span class="material-symbols-outlined text-[22px] mt-0.5 <?= $s['iconColor'] ?>"><?= $s['icon'] ?></span>
    <div class="flex flex-col">
      <span class="font-headline-sm text-sm font-bold"><?= e($flash['title']) ?></span>
      <span class="font-body-md text-xs mt-0.5"><?= e($flash['message']) ?></span>
    </div>
  </div>
  <button type="button" onclick="document.getElementById('flash-alert')?.remove()" class="p-1 rounded-lg hover:bg-black/5 transition-colors">
    <span class="material-symbols-outlined text-[18px]">close</span>
  </button>
</div>
<?php endif; ?>
