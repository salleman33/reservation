function afficher_cacher(id) {
   if (document.getElementById(id).style.display == 'none') {
      document.getElementById(id).style.display = 'inline';
      document.getElementById('bouton_' + id).style.display = 'none';
   } else {
      document.getElementById(id).style.display = 'none';
      document.getElementById('bouton_' + id).style.display = '';
   }
   return true;
}

// Show the options which depend on a switch, or on a given value of a select, of the configuration page
$(document).on('change', '[data-reservation-toggle]', function () {
   const visible = this.type === 'checkbox' ? this.checked : this.value === this.dataset.reservationToggleValue;
   document.getElementById(this.dataset.reservationToggle).classList.toggle('d-none', !visible);
});

// Fill the hidden field of the form which assigns the items to a category
$(document).on('submit', '#formPluginReservationConfigs', function () {
   const field = this.elements.categoryItems;
   if (!field) {
      // main configuration page
      return;
   }
   const select = document.getElementById('select_selectedItems');
   const selected = Array.from(select.options, (option) => Number(option.value));
   const removed = JSON.parse(select.dataset.initialItems).filter((id) => !selected.includes(id));
   // a single field, so that the server never gets a part of the changes only
   field.value = JSON.stringify({selected, removed});
});

/*
 * Inline event handlers (onclick="...") are blocked by the Content-Security-Policy of GLPI.
 * The templates name the action in data-reservation-action, and its parameters in other data attributes.
 */
const reservationActions = {
   toggleItemForm: (element) => afficher_cacher(element.dataset.reservationTarget),
   makeAChange: (element) => makeAChange(element.dataset.reservationUrl),
   checkin: (element) => checkin(element.dataset.reservationId),
   checkout: (element) => checkout(element.dataset.reservationId),
   mailuser: (element) => mailuser(element.dataset.reservationId),
   createCategory: () => createCategory(),
   configCategory: (element) => configCategory(element),
   deleteCategory: (element) => deleteCategory(element),
   addItemToCategory: () => addItemToCategory(),
   removeItemFromCategory: () => removeItemFromCategory(),
   upItemInCategory: () => upItemInCategory(),
   downItemInCategory: () => downItemInCategory(),
};

// Delegated on the document, because the tabs and the new categories are added after the page is loaded
$(document).on('click', '[data-reservation-action]', function (event) {
   // do not follow the "#" links
   event.preventDefault();
   reservationActions[this.dataset.reservationAction](this);
});

$(document).on('change', '.allowMultipleEditCheckbox', function () {
   onClickAllowMultipleEditCheckbox(this);
});

$(document).on('keydown', '#newCategoryTitle', createCategoryEnter);

// Available hardware: selection of the items
$(document).on('change', '.reservation-available-item input', function () {
   updateAvailableItems(this.closest('.reservation-available'));
});

$(document).on('change', '.reservation-select-all', function () {
   // only the items which are shown by the search
   this.closest('[data-reservation-category]')
      .querySelectorAll('.reservation-available-item:not(.d-none) input')
      .forEach((input) => {
         input.checked = this.checked;
      });
   updateAvailableItems(this.closest('.reservation-available'));
});

$(document).on('input', '.reservation-available-search input', function () {
   updateAvailableItems(this.closest('.reservation-available'));
});

/**
 * Apply the search, then update the "select all" checkboxes, the number of selected items and the button
 */
function updateAvailableItems(container) {
   const normalize = (text) => text.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase();
   const search = normalize(container.querySelector('.reservation-available-search input').value.trim());

   let has_result = false;
   container.querySelectorAll('[data-reservation-category]').forEach((category) => {
      const in_title = normalize(category.querySelector('.card-title').textContent).includes(search);
      const items = Array.from(category.querySelectorAll('.reservation-available-item'));
      items.forEach((item) => {
         // the selected items stay visible, because they are sent with the form
         const visible = in_title
            || item.querySelector('input').checked
            || normalize(item.querySelector('.reservation-available-text').textContent).includes(search);
         item.classList.toggle('d-none', !visible);
      });

      const shown = items.filter((item) => !item.classList.contains('d-none'));
      const checked = shown.filter((item) => item.querySelector('input').checked);
      category.classList.toggle('d-none', shown.length === 0);
      has_result = has_result || shown.length > 0;

      const select_all = category.querySelector('.reservation-select-all');
      select_all.checked = shown.length > 0 && checked.length === shown.length;
      select_all.indeterminate = checked.length > 0 && checked.length < shown.length;
   });
   container.querySelector('.reservation-available-no-result').classList.toggle('d-none', has_result);

   const count = container.querySelectorAll('.reservation-available-item input:checked').length;
   container.querySelector('.reservation-selected-count').textContent = count;
   container.querySelector('button[type="submit"]').disabled = count === 0;
}

function createCategoryEnter(event) {
   if (event.key === 'Enter') {
      // do not submit the form
      event.preventDefault();
      createCategory();
   }
}

function addItemToCategory() {
   var left = document.getElementById("select_availableItems");
   var right = document.getElementById("select_selectedItems");

   var collection = left.options;
   for (let i = 0; i < collection.length; i++) {
      var item = collection[i];
      if (item.selected) {
         const option = document.createElement('option');
         option.setAttribute('value', item.value);
         option.appendChild(document.createTextNode(item.innerText));
         right.appendChild(option);
      }      
   }
   $('#select_availableItems option:selected').remove();
}

function removeItemFromCategory() {
   const left = document.getElementById("select_availableItems");
   const right = document.getElementById("select_selectedItems");

   const collection = right.selectedOptions;
   for (let i = 0; i < collection.length; i++) {
      var item = collection[i];
      if (item.selected) {
         const option = document.createElement('option');
         option.setAttribute('value', collection[i].value);
         option.appendChild(document.createTextNode(collection[i].innerText));
         left.appendChild(option);
      }
   }
   $('#select_selectedItems option:selected').remove();
}

function upItemInCategory() {
   var opt = $('#select_selectedItems option:selected');
  
   if(opt.is(':first-child')) {
      opt.insertAfter($('#select_selectedItems option:last-child'));
   }
   else {
      opt.insertBefore(opt.prev());
   }
}

function downItemInCategory() {
   var opt = $('#select_selectedItems option:selected');
  
   if(opt.is(':last-child')) {
      opt.insertBefore($('#select_selectedItems option:first-child'));
   }
   else {
      opt.insertAfter(opt.next());
   }
}


function configCategory(button) {
   const form = document.getElementById("formPluginReservationConfigs");
   const hiddenField = document.createElement('input');
   hiddenField.type = 'hidden';
   hiddenField.name = 'configCategorySubmit';
   hiddenField.value = button.closest('[data-category]').dataset.category;
   form.appendChild(hiddenField);
   form.submit();
}

function deleteCategory(button) {
   button.closest('[data-category]').remove();
}

function createCategory() {
   const titleField = document.getElementById('newCategoryTitle');
   const title = titleField.value.trim();
   const container = document.getElementById('categoriesContainer');
   const exists = Array.from(container.children).some(
      (row) => row.dataset.category.toLowerCase() === title.toLowerCase()
   );

   const valid = /^[a-zA-Z0-9]+$/.test(title) && title !== 'zzpluginnotcategorized' && !exists;
   titleField.classList.toggle('is-invalid', !valid);
   if (!valid) {
      return;
   }
   titleField.value = "";

   const row = document.getElementById('categoryTemplate').content.firstElementChild.cloneNode(true);
   row.dataset.category = title;
   row.querySelector('.category-name').textContent = title;
   const input = row.querySelector('input');
   input.name = 'category_' + title;
   input.value = title;
   container.appendChild(row);
}

var fixHelper = function (e, ui) {
   ui.children().each(function() {
      $(this).width($(this).width());
   });
   return ui;
};

var updateHiddenConfig = function (e, ui) {
   var target = ui.item.offsetParent()[0],
      tr = ui.item[0];

   categoryName = /^[a-zA-Z]+\_([a-zA-Z0-9]+)$/.exec(target.id)[1];
   var input = tr.getElementsByTagName('input')[0];
   input.value = categoryName;

   // maj des index sources
   tbody_source = e.target.getElementsByTagName('tbody')[0];
   for (var i = 0; i < tbody_source.childNodes.length; i++) {
      tbody_source.childNodes[i].getElementsByClassName('index')[0].innerHTML = i + 1;
   }
   // maj des index destination
   tbody_dst = target.getElementsByTagName('tbody')[0];
   for (var i = 0; i < tbody_dst.childNodes.length; i++) {
      tbody_dst.childNodes[i].getElementsByClassName('index')[0].innerHTML = i + 1;
   }
};


// Handle click event on the Allow Multiple Edit checkbox on the menu.class.php
function onClickAllowMultipleEditCheckbox(checkbox) {
   var showIfMultiEditEnabledElements = document.getElementsByClassName('showIfMultiEditEnabled');
   var hideIfMultiEditEnabledElements = document.getElementsByClassName('hideIfMultiEditEnabled');
   var allowMultipleEditCheckboxElements = document.getElementsByClassName('allowMultipleEditCheckbox');

   for (var i = 0; i < showIfMultiEditEnabledElements.length; i++)
      showIfMultiEditEnabledElements[i].style.display = (checkbox.checked ? "table-cell" : "none");
   for (var i = 0; i < hideIfMultiEditEnabledElements.length; i++)
      hideIfMultiEditEnabledElements[i].style.display = (checkbox.checked ? "none" : "table-cell");

   // Sync checkboxes through tabs
   for (var i = 0; i < allowMultipleEditCheckboxElements.length; i++)
      allowMultipleEditCheckboxElements[i].checked = checkbox.checked;
}


function checkin(resa_id) {
   $.ajax({
      type: "GET",
      url: window.location.origin + window.location.pathname+'/../query.php',
      data: "checkin="+resa_id,
      success: function() {
         document.getElementById('checkin'+resa_id).innerHTML = "checked in !";
      },
      error: function() {
         document.getElementById('checkin'+resa_id).innerHTML = "error...";
      }
   });
}

function checkout(resa_id) {
   $.ajax({
      type: "GET",
      url: window.location.origin + window.location.pathname+'/../query.php',
      data: "checkout="+resa_id,
      success: function() {
         document.getElementById('checkout'+resa_id).innerHTML = "checked out !";
      },
      error: function() {
         document.getElementById('checkout'+resa_id).innerHTML = "error...";
      }
   });
}

function mailuser(resa_id) {
   $.ajax({
      type: "GET",
      url: window.location.origin + window.location.pathname+'/../query.php',
      data: "mailuser="+resa_id,
      success: function() {
         document.getElementById('mailed'+resa_id).innerHTML = "mail sent";
      },
      error: function() {
         document.getElementById('mailed'+resa_id).innerHTML = "error...";
      }
   });
}

function makeAChange(redirect) {
   $.ajax({
      type: "GET",
      url: window.location.origin + window.location.pathname+'/../query.php',
      data: "change_in_progress",
      success: function() {
         location.href = redirect;
      },
      error: function() {
         console.log("error");
      }
   });
}