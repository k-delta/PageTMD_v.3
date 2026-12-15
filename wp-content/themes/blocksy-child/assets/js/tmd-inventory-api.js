(function () {
  const normalize = (value) => String(value || '').trim().toLocaleLowerCase('es');

  const exactMatch = (actual, expected) => {
    return !expected || normalize(actual) === normalize(expected);
  };

  const rangeMatch = (actual, range) => {
    if (!range) {
      return true;
    }

    const height = Number.parseFloat(actual);
    if (!Number.isFinite(height) || height <= 0) {
      return false;
    }

    const [minimum, maximum] = range.split('-', 2).map(Number);
    return height >= minimum && (maximum <= 0 || height < maximum);
  };

  const activePromotion = (card, now = Date.now()) => {
    const offer = card?.promocion;
    return Number.isInteger(offer?.porcentaje) && offer.porcentaje >= 1 && offer.porcentaje <= 99
      && Number.isSafeInteger(offer.validUntil) && now < offer.validUntil * 1000 ? offer : null;
  };

  const cardMatches = (card, filters, now = Date.now()) => {
    const values = card?.filters || {};
    return (filters.promotion !== '1' || Boolean(activePromotion(card, now)))
      && exactMatch(values.brand, filters.brand)
      && exactMatch(values.category, filters.category)
      && exactMatch(values.subcategory, filters.subcategory)
      && rangeMatch(values.collapsedHeight, filters.collapsedHeight)
      && rangeMatch(values.liftHeight, filters.liftHeight)
      && exactMatch(values.condition, filters.condition)
      && exactMatch(values.operator, filters.operator)
      && exactMatch(values.reach, filters.reach)
      && exactMatch(values.voltage, filters.voltage)
      && exactMatch(values.capacity, filters.capacity);
  };

  const clearPreservedFilters = (form) => {
    form.querySelectorAll('[data-api-preserved-filter]').forEach((input) => {
      input.value = '';
    });
  };

  const restoreFormControls = (form, search) => {
    const params = new URLSearchParams(search);
    form.querySelectorAll('[name]').forEach((control) => {
      control.value = params.get(control.name) || '';
    });
  };

  const pageItems = (items, page, perPage) => {
    const firstVisible = (page - 1) * perPage;
    return items.slice(firstVisible, firstVisible + perPage);
  };

  const parsePayload = (text) => {
    try {
      const payload = JSON.parse(String(text || ''));
      return Array.isArray(payload?.items) ? payload.items : null;
    } catch (error) {
      return null;
    }
  };

  if (typeof module !== 'undefined' && module.exports) {
    module.exports = {
      normalize,
      exactMatch,
      rangeMatch,
      cardMatches,
      activePromotion,
      clearPreservedFilters,
      restoreFormControls,
      pageItems,
      parsePayload,
    };
  }

  if (typeof document === 'undefined') {
    return;
  }

  document.addEventListener('DOMContentLoaded', () => {
    let expiryTimer;
    const suppressExpiredBadges = () => {
      clearTimeout(expiryTimer);
      const now = Date.now();
      let next = Infinity;
      document.querySelectorAll('[data-api-promotion-until]').forEach((badge) => {
        const until = Number(badge.dataset.apiPromotionUntil) * 1000;
        if (!Number.isFinite(until) || until <= now) badge.remove();
        else next = Math.min(next, until);
      });
      if (Number.isFinite(next)) expiryTimer = setTimeout(suppressExpiredBadges, Math.max(0, next - now));
    };
    suppressExpiredBadges();
    window.addEventListener('pageshow', suppressExpiredBadges);
    document.addEventListener('visibilitychange', suppressExpiredBadges);

    const prepareImage = (image) => {
    const showFallback = () => {
      image.parentElement?.classList.add('is-missing');
      image.remove();
    };

    image.addEventListener('error', showFallback, { once: true });
    if (image.complete && image.naturalWidth === 0) {
      showFallback();
    }
    };

    document.querySelectorAll('.tmd-api-card img, .tmd-api-detail-image img').forEach(prepareImage);

  const form = document.querySelector('.tmd-api-filters');
  const results = document.querySelector('[data-tmd-api-results]');

  if (!form || !results) {
    return;
  }

  const grid = results.querySelector('.tmd-api-grid');
  const payloadNode = results.querySelector('[data-tmd-api-items]');
  const statusCount = results.querySelector('[data-tmd-api-status] strong');
  const emptyMessage = results.querySelector('[data-tmd-api-empty]');
  const pagination = results.querySelector('[data-tmd-api-pagination]');
  const equipmentBanner = document.querySelector('[data-equipment-promo]');
  const generalBanner = document.querySelector('[data-catalog-general-banner]');
  const equipmentViews = results.querySelector('[data-equipment-views]');
  const equipmentCount = equipmentViews?.querySelector('[data-equipment-count]');
  const equipmentViewLinks = document.querySelectorAll('[data-equipment-view]');
  const slides = Array.from(equipmentBanner?.querySelectorAll('[data-equipment-slide]') || []);
  const dots = Array.from(equipmentBanner?.querySelectorAll('[data-equipment-dot]') || []);
  const controls = equipmentBanner?.querySelector('[data-equipment-controls]');
  let selectedSlide = '0';
  let availableSlides = [];
  const promotionFilter = form.querySelector('[name="api_promocion"]');
  let promotionTimer;
  const perPage = Math.max(1, Number.parseInt(results.dataset.apiPerPage || '12', 10));
  const resultLabel = results.dataset.apiLabel || 'equipos';
  const batteryCatalog = results.dataset.apiType === 'bateria';
  const categorySelect = form.querySelector('select[name="api_categoria"]');
  const subcategorySelect = form.querySelector('select[name="api_subcategoria"]');
  let currentPage = 1;

  const cards = parsePayload(payloadNode?.textContent || '');

  if (!grid || !cards) {
    return;
  }

  const values = () => {
    const data = new FormData(form);

    return {
      promotion: data.get('api_promocion') === '1' ? '1' : '',
      brand: data.get('api_marca') || '',
      category: data.get('api_categoria') || '',
      subcategory: data.get('api_subcategoria') || '',
      collapsedHeight: data.get('api_altura_colapsada') || '',
      liftHeight: data.get('api_altura_levante') || '',
      condition: data.get('api_condicion') || '',
      operator: data.get('api_operario') || '',
      reach: data.get('api_reach') || '',
      voltage: data.get('api_voltaje') || '',
      capacity: data.get('api_capacidad') || '',
    };
  };

  const updateSubcategoryOptions = () => {
    if (!categorySelect || !subcategorySelect) {
      return;
    }

    const category = categorySelect.value;
    Array.from(subcategorySelect.options).forEach((option) => {
      if (!option.value) {
        return;
      }
      const visible = !category || exactMatch(option.dataset.apiCategory, category);
      option.hidden = !visible;
      option.disabled = !visible;
    });

    if (subcategorySelect.selectedOptions[0]?.disabled) {
      subcategorySelect.value = '';
    }
  };

  const syncUrl = (pushHistory) => {
    const url = new URL(form.action, window.location.origin);
    const data = new FormData(form);

    data.forEach((value, key) => {
      if (value) {
        url.searchParams.set(key, value);
      }
    });

    const historyUrl = url.pathname + url.search;
    if (pushHistory && historyUrl !== window.location.pathname + window.location.search) {
      window.history.pushState({}, '', historyUrl);
    } else {
      window.history.replaceState({}, '', historyUrl);
    }
    equipmentViewLinks.forEach((link) => {
      const target = new URL(url);
      if (link.dataset.equipmentView === '1') target.searchParams.set('api_promocion', '1');
      else target.searchParams.delete('api_promocion');
      target.hash = 'tmd-api-results';
      link.href = target.href;
    });
  };

  const createCard = (card) => {
    const article = document.createElement('article');
    article.className = String(card?.classes?.card || 'tmd-api-card');

    const filters = card?.filters || {};
    article.dataset.apiBrand = String(filters.brand || '');
    article.dataset.apiCategory = String(filters.category || '');
    article.dataset.apiSubcategory = String(filters.subcategory || '');
    article.dataset.apiCondition = String(filters.condition || '');
    article.dataset.apiCollapsedHeight = String(filters.collapsedHeight || '');
    article.dataset.apiLiftHeight = String(filters.liftHeight || '');
    article.dataset.apiOperator = String(filters.operator || '');
    article.dataset.apiReach = String(filters.reach || '');
    article.dataset.apiVoltage = String(filters.voltage || '');
    article.dataset.apiCapacity = String(filters.capacity || '');

    const imageLink = document.createElement('a');
    imageLink.className = String(card?.classes?.image || '');
    imageLink.href = String(card?.detailUrl || '');
    imageLink.setAttribute('aria-label', `Ver ${String(card?.title || '')}`);
    if (card?.image) {
      const image = document.createElement('img');
      image.src = String(card.image);
      image.alt = String(card?.title || '');
      image.loading = 'lazy';
      imageLink.append(image);
      prepareImage(image);
    }
    article.append(imageLink);

    const body = document.createElement('div');
    body.className = String(card?.classes?.body || '');
    const tags = document.createElement('div');
    tags.className = 'tmd-api-tags';
    (Array.isArray(card?.tags) ? card.tags : []).forEach((tag) => {
      const tagNode = document.createElement('span');
      tagNode.className = String(tag?.className || '');
      tagNode.textContent = String(tag?.label || '');
      tags.append(tagNode);
    });
    body.append(tags);
    const offer = activePromotion(card);
    if (offer) {
      const badge = document.createElement('span');
      badge.className = 'tmd-api-promotion';
      badge.dataset.apiPromotionUntil = String(offer.validUntil);
      const label = document.createElement('span');
      label.textContent = 'PROMOCIÓN';
      const percentage = document.createElement('strong');
      percentage.textContent = offer.porcentaje + '% OFF';
      badge.append(label, ' ', percentage);
      badge.classList.add('tmd-api-promotion--photo');
      article.append(badge);
    }

    const heading = document.createElement('h3');
    const titleLink = document.createElement('a');
    titleLink.href = String(card?.detailUrl || '');
    titleLink.textContent = String(card?.title || '');
    heading.append(titleLink);
    body.append(heading);
    if (card?.summary) {
      const summary = document.createElement('p');
      summary.className = 'tmd-api-card-summary';
      summary.textContent = card.summary;
      body.append(summary);
    }

    const specs = document.createElement('div');
    specs.className = 'tmd-api-specs';
    (Array.isArray(card?.specs) ? card.specs : []).forEach((spec) => {
      const row = document.createElement('div');
      const label = document.createElement('span');
      const value = document.createElement('strong');
      label.textContent = String(spec?.label || '');
      value.textContent = String(spec?.value || '');
      row.append(label, value);
      specs.append(row);
    });
    body.append(specs);

    const actions = document.createElement('div');
    actions.className = 'tmd-api-actions';
    const detailLink = document.createElement('a');
    detailLink.className = 'is-primary';
    detailLink.href = String(card?.detailUrl || '');
    detailLink.textContent = 'Ver ficha';
    const contactLink = document.createElement('a');
    contactLink.href = String(card?.contactUrl || '');
    contactLink.textContent = 'Cotizar';
    actions.append(detailLink, contactLink);
    body.append(actions);
    article.append(body);

    return article;
  };

  const renderPagination = (totalPages) => {
    if (!pagination) {
      return;
    }

    pagination.replaceChildren();
    pagination.hidden = totalPages <= 1;

    if (totalPages <= 1) {
      return;
    }

    const goToPage = (page) => {
      currentPage = page;
      render(false);
      results.scrollIntoView({ behavior: 'smooth', block: 'start' });
    };

    const previous = document.createElement('button');
    previous.type = 'button';
    previous.textContent = '←';
    previous.className = 'is-nav';
    previous.setAttribute('aria-label', 'Página anterior');
    previous.disabled = currentPage === 1;
    if (!previous.disabled) {
      previous.addEventListener('click', () => goToPage(currentPage - 1));
    }
    pagination.append(previous);

    for (let page = 1; page <= totalPages; page += 1) {
      const button = document.createElement('button');
      button.type = 'button';
      button.textContent = String(page);
      button.className = page === currentPage ? 'is-current' : '';
      button.setAttribute('aria-label', `Página ${page}`);
      if (page === currentPage) {
        button.setAttribute('aria-current', 'page');
      }
      button.addEventListener('click', () => goToPage(page));
      pagination.append(button);
    }

    const next = document.createElement('button');
    next.type = 'button';
    next.textContent = '→';
    next.className = 'is-nav';
    next.setAttribute('aria-label', 'Página siguiente');
    next.disabled = currentPage === totalPages;
    if (!next.disabled) {
      next.addEventListener('click', () => goToPage(currentPage + 1));
    }
    pagination.append(next);
  };

  const showSlide = (value) => {
    selectedSlide = value;
    slides.forEach((slide) => { slide.hidden = slide.dataset.equipmentSlide !== value; });
    dots.forEach((dot) => {
      if (dot.dataset.equipmentDot === value) dot.setAttribute('aria-current', 'true');
      else dot.removeAttribute('aria-current');
    });
  };

  const updateEquipmentBanner = (offers) => {
    if (!equipmentBanner) return;
    const percentages = new Set(offers.map((card) => String(card.promocion.porcentaje)));
    equipmentBanner.hidden = percentages.size === 0;
    if (generalBanner) generalBanner.hidden = !equipmentBanner.hidden;
    availableSlides = slides.map((slide) => slide.dataset.equipmentSlide)
      .filter((value) => value === '0' || percentages.has(value));
    equipmentBanner.querySelectorAll('[data-equipment-ticket]').forEach((ticket) => {
      ticket.hidden = !percentages.has(ticket.dataset.equipmentTicket);
    });
    dots.forEach((dot) => { dot.hidden = !availableSlides.includes(dot.dataset.equipmentDot); });
    if (controls) controls.hidden = availableSlides.length < 2;
    showSlide(availableSlides.includes(selectedSlide) ? selectedSlide : '0');
  };

  controls?.addEventListener('click', (event) => {
    const button = event.target.closest('button');
    if (!button) return;
    const { equipmentDot, equipmentStep } = button.dataset;
    if (equipmentDot !== undefined) {
      showSlide(equipmentDot);
    } else if (equipmentStep) {
      const index = availableSlides.indexOf(selectedSlide);
      const next = (index + Number(equipmentStep) + availableSlides.length) % availableSlides.length;
      showSlide(availableSlides[next]);
    }
  });

  function render(resetPage = true, preserveGrid = false, pushHistory = false) {
    clearTimeout(promotionTimer);
    const now = Date.now();
    const offers = cards.filter((card) => activePromotion(card, now));
    updateEquipmentBanner(offers);
    const deadlines = offers.map((card) => card.promocion.validUntil * 1000);
    if (deadlines.length) {
      promotionTimer = setTimeout(() => render(false), Math.max(0, Math.min(...deadlines) - now));
    }
    const filters = values();
    const promoted = filters.promotion === '1';
    const matchingCards = cards.filter((card) => cardMatches(card, filters, now));

    if (resetPage) {
      currentPage = 1;
    }

    const totalPages = Math.max(1, Math.ceil(matchingCards.length / perPage));
    currentPage = Math.min(currentPage, totalPages);
    const visibleCards = pageItems(matchingCards, currentPage, perPage);
    if (!preserveGrid) {
      grid.replaceChildren(...visibleCards.map(createCard));
    }

    if (statusCount) {
      const label = matchingCards.length === 1
        ? (resultLabel === 'baterías' ? 'batería disponible' : 'equipo disponible')
        : `${resultLabel} disponibles`;
      statusCount.textContent = `${matchingCards.length} ${label}`;
    }

    if (equipmentViews && equipmentCount) {
      equipmentViews.hidden = !offers.length && !promoted;
      const count = matchingCards.length;
      const singular = batteryCatalog ? 'batería' : 'equipo';
      const noun = count === 1 ? singular : resultLabel;
      const suffix = promoted ? 'en promoción' : (count === 1 ? 'disponible' : 'disponibles');
      equipmentCount.textContent = count + ' ' + noun + ' ' + suffix;
      equipmentViewLinks.forEach((link) => {
        if (!equipmentViews.contains(link)) return;
        if (link.dataset.equipmentView === filters.promotion) link.setAttribute('aria-current', 'true');
        else link.removeAttribute('aria-current');
        if (link.dataset.equipmentView === '1') link.hidden = !offers.length;
      });
    }

    if (emptyMessage) {
      if (equipmentViews) {
        emptyMessage.textContent = promoted
          ? 'No encontramos ' + (batteryCatalog ? 'baterías' : 'montacargas') + ' en promoción con estos filtros.'
          : 'No encontramos resultados con estos filtros.';
      }
      emptyMessage.hidden = matchingCards.length !== 0;
    }

    renderPagination(matchingCards.length ? totalPages : 0);
    syncUrl(pushHistory);
  }

  form.addEventListener('change', () => {
    updateSubcategoryOptions();
    render(true);
  });
  form.addEventListener('submit', (event) => {
    event.preventDefault();
    render(true);
  });

  const clearLink = form.querySelector('a[href]');
  clearLink?.addEventListener('click', (event) => {
    event.preventDefault();
    form.reset();
    if (promotionFilter) promotionFilter.value = '';
    clearPreservedFilters(form);
    updateSubcategoryOptions();
    render(true);
  });

  window.addEventListener('popstate', () => {
    restoreFormControls(form, window.location.search);
    updateSubcategoryOptions();
    render(true);
  });

  equipmentViewLinks.forEach((link) => {
    link.addEventListener('click', (event) => {
      if (!promotionFilter || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
      event.preventDefault();
      promotionFilter.value = link.dataset.equipmentView;
      render(true, false, true);
      if (equipmentBanner?.contains(link) || equipmentViews?.hidden) {
        const focusTarget = equipmentViews?.hidden ? results : equipmentCount;
        focusTarget?.focus({ preventScroll: true });
        results.scrollIntoView({ block: 'start' });
      }
    });
  });
  window.addEventListener('pageshow', () => render(false));
  document.addEventListener('visibilitychange', () => {
    if (!document.hidden) render(false);
  });

  updateSubcategoryOptions();
  render(true);
  });
})();
