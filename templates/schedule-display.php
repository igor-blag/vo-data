<?php if (!defined('ABSPATH')) exit; ?>
<section class="vo-schedule" aria-label="<?php echo esc_attr($heading); ?>">
    <h3><?php echo esc_html($heading); ?></h3>
    <div class="vo-schedule-events">
        <?php foreach ($events as $event) : ?>
            <article class="vo-schedule-event">
                <h4><?php echo esc_html($types[$event['event_type']] ?? $event['event_type']); ?><?php if ($event['title'] !== '') echo ': ' . esc_html($event['title']); ?></h4>
                <?php $date = vo_data_schedule_date_label($event); ?>
                <?php if ($date !== '' || $event['time_start'] !== '') : ?>
                    <p class="vo-schedule-when"><?php echo esc_html($date); ?><?php if ($date !== '' && $event['time_start'] !== '') echo ', '; ?><?php echo esc_html($event['time_start']); ?></p>
                <?php endif; ?>
                <dl>
                    <?php foreach (['profile' => 'Профиль', 'class_grades' => 'Классы', 'registration_time' => 'Начало регистрации', 'venue' => 'Место проведения', 'address' => 'Адрес'] as $field => $label) : ?>
                        <?php if ($event[$field] !== '') : ?>
                            <div><dt><?php echo esc_html($label); ?></dt><dd><?php echo esc_html($field === 'class_grades' ? str_replace(',', ', ', $event[$field]) : $event[$field]); ?></dd></div>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </dl>
                <?php if ($event['notes'] !== '') : ?><p class="vo-schedule-notes"><?php echo nl2br(esc_html($event['notes'])); ?></p><?php endif; ?>
                <?php if ($event['url'] !== '') : ?><p><a href="<?php echo esc_url($event['url']); ?>">Документ или подробная информация</a></p><?php endif; ?>
            </article>
        <?php endforeach; ?>
    </div>
</section>
