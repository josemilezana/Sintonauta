<form id="pi-panel" class="pi-panel" hidden aria-label="Filtros de Podcast Index">
  <section id="pi-subjects" aria-labelledby="pi-subject-title">
    <div class="pi-section-head">
      <h3 id="pi-subject-title" tabindex="-1">Categorías</h3>
      <button type="button" class="pi-reset" id="pi-reset">Restablecer filtros</button>
    </div>
    <div id="pi-categories" class="pi-categories" role="group" aria-labelledby="pi-subject-title"></div>
  </section>
  <div class="pi-first-row">
    <div class="pi-picker" id="pi-lang-field">
      <span class="pi-field-label" id="pi-lang-label">Idioma</span>
      <button type="button" class="pi-trigger" id="pi-lang" aria-haspopup="listbox" aria-expanded="false" aria-controls="pi-lang-menu" aria-labelledby="pi-lang-label pi-lang-value">
        <span class="pi-selection" id="pi-lang-value">Todos</span><svg class="pi-icon" width="18" height="18" aria-hidden="true" focusable="false"><use href="assets/podcast-filter-icons.svg#down"></use></svg>
      </button>
      <ul class="pi-menu" id="pi-lang-menu" role="listbox" aria-labelledby="pi-lang-label" tabindex="-1" hidden></ul>
    </div>
    <div class="pi-picker" id="pi-host-field">
      <span class="pi-field-label" id="pi-host-label">Fuente</span>
      <button type="button" class="pi-trigger" id="pi-host" aria-haspopup="listbox" aria-expanded="false" aria-controls="pi-host-menu" aria-labelledby="pi-host-label pi-host-value">
        <span class="pi-selection" id="pi-host-value">Todas</span><svg class="pi-icon" width="18" height="18" aria-hidden="true" focusable="false"><use href="assets/podcast-filter-icons.svg#down"></use></svg>
      </button>
      <ul class="pi-menu" id="pi-host-menu" role="listbox" aria-labelledby="pi-host-label" tabindex="-1" hidden></ul>
    </div>
  </div>
  <details id="pi-other" class="pi-other">
    <summary>Otros filtros <span class="pi-count" id="pi-other-count" hidden></span><svg class="pi-icon" width="18" height="18" aria-hidden="true" focusable="false"><use href="assets/podcast-filter-icons.svg#down"></use></svg></summary>
    <div class="pi-other-fields">
      <label>Último episodio<select id="pi-recent">
        <option value="">Cualquier fecha</option>
        <?php foreach ([7,30,90,180] as $days): ?><option value="<?=$days?>">Últimos <?=$days?> días</option><?php endforeach; ?>
        <option value="year">Último año</option><option value="archive">Más de un año sin publicar</option>
      </select></label>
      <label>Número de episodios<select id="pi-count"><option value="">Todos</option>
        <?php foreach ([10,25,50,100,250,500,1000] as $n): ?><option value="<?=$n?>">Al menos <?=number_format($n,0,',','.')?></option><?php endforeach; ?>
        <option value="custom">Intervalo personalizado</option>
      </select></label>
      <div id="pi-range" class="pi-range" hidden>
        <label>Mínimo<input id="pi-min" type="number" min="0" max="2147483647" step="1" inputmode="numeric" aria-describedby="pi-range-error"></label>
        <label>Máximo<input id="pi-max" type="number" min="0" max="2147483647" step="1" inputmode="numeric" aria-describedby="pi-range-error"></label>
      </div>
      <p class="pi-field-error" id="pi-range-error" role="status" hidden></p>
      <label>Antigüedad<select id="pi-age">
        <option value="">Cualquiera</option><option value="under1">Menos de 1 año</option>
        <option value="1to3">Entre 1 y 3 años</option><option value="3to5">Entre 3 y 5 años</option>
        <option value="over5">Más de 5 años</option><option value="over10">Más de 10 años</option>
      </select></label>
      <label>Autor o productora<input id="pi-author" maxlength="80" autocomplete="off"></label>
      <label>Contenido explícito<select id="pi-explicit">
        <option value="">Todos</option><option value="exclude">Excluir contenido explícito</option><option value="only">Solo contenido explícito</option>
      </select><small class="pi-field-note">El índice puede marcar 0 si el editor omite la declaración.</small></label>
      <label>Tipo de podcast<select id="pi-kind">
        <option value="">Todos</option><option value="episodic">Episódico</option><option value="serial">Serializado</option>
      </select></label>
    </div>
  </details>
</form>
<p id="pi-pref-status" class="directory-feedback" role="status"></p>
<script type="application/json" id="pi-preferences"><?=json_encode((object)($user['pi_preferences'] ?? ['lang'=>'es']),JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_INVALID_UTF8_SUBSTITUTE)?></script>
<script type="application/json" id="pi-taxonomy"><?=json_encode(json_decode(file_get_contents(__DIR__.'/podcast-categories.json'),true,512,JSON_THROW_ON_ERROR),JSON_HEX_TAG|JSON_INVALID_UTF8_SUBSTITUTE)?></script>
