<?php
defined('CLASSYAR_APP') || die('Error: 404. page not found');
?>
<?php require_once __DIR__ . '/../layouts/header.php'; ?>

<div class="max-w-7xl mx-auto px-4 py-10">

    <?php if (!empty($msg)): ?>
        <div class="mb-6 p-4 rounded-2xl
            <?php if (isset($msgType) && $msgType === 'success'): ?>
                bg-green-100 text-green-700 border border-green-300
            <?php elseif (isset($msgType) && $msgType === 'error'): ?>
                bg-red-100 text-red-700 border border-red-300
            <?php else: ?>
                bg-blue-100 text-blue-700 border border-blue-300
            <?php endif; ?>
        ">
            <?= htmlspecialchars($msg) ?>
        </div>
    <?php endif; ?>

    <h2 class="text-2xl font-bold mb-6">مکان‌ها</h2>

    <div class="mb-6 p-4 rounded-3xl glass-card">
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 items-end">
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">جستجو</label>
                <input type="text" id="roomSearch" placeholder="نام مکان..."
                       class="w-full rounded-xl border border-slate-200 px-3 py-2 bg-white/80 focus:ring-2 focus:ring-teal-200 focus:border-teal-400">
            </div>
            <div class="flex items-center justify-between gap-2">
                <div class="text-xs text-gray-500" id="roomFilterCount"></div>
                <button type="button" id="roomToggleAll" class="px-3 py-1.5 rounded-xl border border-slate-200 bg-white/80 text-xs font-semibold text-slate-700 hover:bg-slate-100 transition">
                    نمایش همه
                </button>
            </div>
        </div>
    </div>

    <?php if ($userRole === 'admin'): ?>
        <div class="mb-6 p-4 rounded-3xl glass-card" id="addRoomSection">
            <h3 class="font-bold mb-2">اضافه کردن مکان جدید</h3>
            <form id="addRoomForm" class="flex gap-2">
                <input type="text" name="name" placeholder="نام مکان" required
                       class="px-3 py-2 rounded-xl border border-slate-200 flex-1 bg-white/80 focus:ring-2 focus:ring-teal-200 focus:border-teal-400">
                <button type="submit" class="px-4 py-2 rounded-2xl bg-gradient-to-r from-teal-600 to-emerald-500 text-white font-bold shadow-md hover:opacity-90 transition">
                    اضافه کردن
                </button>
            </form>
            <div id="addRoomMsg" class="mt-2"></div>
        </div>
    <?php endif; ?>

    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-6" id="roomsGrid">
        <?php foreach ($rooms as $room): ?>
            <div class="rounded-3xl p-6 flex flex-col justify-between room-card glass-card hover:-translate-y-0.5 transition"
                 data-id="<?= $room['id'] ?>"
                 data-name="<?= htmlspecialchars($room['name']) ?>">
                <h3 class="text-lg font-semibold mb-4"><?= htmlspecialchars($room['name']) ?></h3>
                <div class="flex flex-wrap gap-3 mt-auto">
                    <button class="viewBtn px-4 py-2 rounded-xl bg-gradient-to-r from-sky-500 to-indigo-600 text-white text-sm font-bold hover:opacity-90 transition"
                            data-id="<?= $room['id'] ?>" data-name="<?= htmlspecialchars($room['name']) ?>">
                        مشاهده
                    </button>

                    <?php if ($userRole === 'admin'): ?>
                        <button class="editBtn px-4 py-2 rounded-xl bg-gradient-to-r from-amber-400 to-orange-500 text-white text-sm font-bold hover:opacity-90 transition"
                                data-id="<?= $room['id'] ?>" data-name="<?= htmlspecialchars($room['name']) ?>">
                            ویرایش
                        </button>
                        <button class="deleteBtn px-4 py-2 rounded-xl bg-gradient-to-r from-rose-500 to-red-600 text-white text-sm font-bold hover:opacity-90 transition"
                                data-id="<?= $room['id'] ?>" data-name="<?= htmlspecialchars($room['name']) ?>">
                            حذف
                        </button>
                    <?php endif; ?>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
    <p id="roomsEmptyState" class="text-gray-500 <?= !empty($rooms) ? 'hidden' : '' ?>">هیچ مکانی یافت نشد.</p>
    <div id="roomPager" class="mt-6 flex items-center justify-center gap-2"></div>
</div>

<div id="floatingMsg"
     class="fixed top-4 left-1/2 transform -translate-x-1/2 px-6 py-3 rounded-2xl text-white font-bold shadow-lg hidden z-[9999]">
</div>

<div id="viewModal" class="fixed inset-0 hidden z-50 flex justify-center items-center">
    <div class="absolute inset-0 bg-black bg-opacity-50 backdrop-blur"></div>
    <div class="flex items-center justify-center content-center h-full">
        <div class="rounded-3xl p-8 w-full max-w-md relative z-10 glass-card">
            <button id="closeViewModal"
                    class="absolute top-4 right-4 text-white bg-red-500 hover:bg-red-600 w-7 h-7 text-2xl rounded-full flex items-center justify-center font-bold">
                &times;
            </button>
            <h2 class="text-2xl font-bold mb-4 text-center" id="viewRoomName"></h2>
            <p class="text-center">اطلاعات بیشتری در مورد این مکان اینجا نمایش داده می‌شود.</p>
        </div>
    </div>
</div>

<div id="editModal" class="fixed inset-0 hidden z-50 flex justify-center items-center">
    <div class="absolute inset-0 bg-black bg-opacity-50 backdrop-blur"></div>
    <div class="flex items-center justify-center content-center h-full">
        <div class="rounded-3xl p-8 w-full max-w-md relative z-10 glass-card">
            <button id="closeEditModal"
                    class="absolute top-4 right-4 text-white bg-red-500 hover:bg-red-600 w-7 h-7 text-2xl rounded-full flex items-center justify-center font-bold">
                &times;
            </button>
            <h2 class="text-2xl font-bold mb-4 text-center">ویرایش مکان</h2>
            <form id="editRoomForm" class="space-y-4">
                <input type="hidden" name="id" id="editRoomId">
                <div>
                    <label for="editRoomName" class="block text-sm font-medium text-gray-700 mb-1">نام مکان</label>
                    <input type="text" name="name" id="editRoomName" required
                        class="w-full rounded-2xl border-gray-300 focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 px-4 py-2">
                </div>
                <button type="submit"
                        class="px-6 py-2 rounded-2xl bg-gradient-to-r from-yellow-400 to-orange-500 text-white font-bold hover:opacity-90 transition w-full">
                    بروزرسانی
                </button>
            </form>
        </div>
    </div>
</div>

<div id="deleteModal" class="fixed inset-0 hidden z-50 flex justify-center items-center">
    <div class="absolute inset-0 bg-black bg-opacity-50 backdrop-blur"></div>
    <div class="flex items-center justify-center content-center h-full">
        <div class="rounded-3xl p-8 w-full max-w-md relative z-10 text-center glass-card">
            <button id="closeDeleteModal"
                    class="absolute top-4 right-4 text-white bg-red-500 hover:bg-red-600 w-7 h-7 text-2xl rounded-full flex items-center justify-center font-bold">
                &times;
            </button>
            <h2 class="text-2xl font-bold mb-4 text-red-600">حذف مکان</h2>
            <p class="mb-4">آیا مطمئن هستید که می‌خواهید این مکان را حذف کنید؟</p>
            <p class="font-bold text-red-600 mb-4" id="deleteRoomName"></p>
            <form id="deleteRoomForm">
                <input type="hidden" name="id" id="deleteRoomId">
                <div class="mb-4">
                    <label for="confirmName" class="block text-sm font-medium text-gray-700 mb-1">برای تأیید نام مکان را وارد کنید👇</label>
                    <input type="text" id="confirmName" name="name" required
                        class="w-full rounded-2xl border-gray-300 focus:ring-2 focus:ring-red-500 focus:border-red-500 px-4 py-2">
                </div>
                <div class="flex items-center justify-center gap-3">
                    <button type="submit"
                            class="px-6 py-2 rounded-2xl bg-gradient-to-r from-red-500 to-pink-600 text-white font-bold hover:opacity-90 transition">
                        بله، حذف شود
                    </button>
                    <button type="button" id="cancelDelete"
                            class="px-6 py-2 rounded-2xl bg-gradient-to-r from-gray-400 to-gray-600 text-white font-bold hover:opacity-90 transition">
                        انصراف
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
// تابع نمایش پیام شناور
function showFloatingMsg(text, type='success') {
    let msgDiv = $('#floatingMsg');
    msgDiv.text(text)
          .removeClass('bg-green-600 bg-red-600')
          .addClass(type === 'success' ? 'bg-green-600' : 'bg-red-600')
          .fadeIn(200);
    setTimeout(() => { msgDiv.fadeOut(500); }, 3000);
}

function escapeHtml(value) {
    return String(value ?? '').replace(/[&<>"']/g, function(ch) {
        switch (ch) {
            case '&': return '&amp;';
            case '<': return '&lt;';
            case '>': return '&gt;';
            case '"': return '&quot;';
            case "'": return '&#39;';
            default: return ch;
        }
    });
}

function createRoomCardHtml(id, name, canManage) {
    const safeId = Number(id) || 0;
    const safeName = escapeHtml(name);
    const manageButtons = canManage ? `
        <button class="editBtn px-4 py-2 rounded-xl bg-gradient-to-r from-yellow-400 to-orange-500 text-white text-sm font-bold hover:opacity-90 transition"
            data-id="${safeId}" data-name="${safeName}">ویرایش</button>
        <button class="deleteBtn px-4 py-2 rounded-xl bg-gradient-to-r from-red-500 to-pink-600 text-white text-sm font-bold hover:opacity-90 transition"
            data-id="${safeId}" data-name="${safeName}">حذف</button>
    ` : '';

    return `
        <div class="rounded-3xl p-6 flex flex-col justify-between room-card glass-card hover:-translate-y-0.5 transition" data-id="${safeId}" data-name="${safeName}">
            <h3 class="text-lg font-semibold mb-4">${safeName}</h3>
            <div class="flex flex-wrap gap-3 mt-auto">
                <button class="viewBtn px-4 py-2 rounded-xl bg-gradient-to-r from-blue-500 to-indigo-600 text-white text-sm font-bold hover:opacity-90 transition"
                    data-id="${safeId}" data-name="${safeName}">مشاهده</button>
                ${manageButtons}
            </div>
        </div>`;
}

$(function(){
    const canManageRoom = <?= ($userRole === 'admin') ? 'true' : 'false' ?>;
    const roomPerPage = 12;
    let roomPage = 1;
    let roomShowAll = false;
    // بستن مودال‌ها با دکمه
    $('#closeViewModal').click(() => $('#viewModal').fadeOut(200));
    $('#closeEditModal').click(() => $('#editModal').fadeOut(200));
    $('#closeDeleteModal, #cancelDelete').click(() => $('#deleteModal').fadeOut(200));

    // بستن مودال‌ها با کلیک روی پس‌زمینه (overlay)
    $('#viewModal, #editModal, #deleteModal').click(function(e){
        if(e.target === this) $(this).fadeOut(200);
    });

    // اضافه کردن مکان
    $('#addRoomForm').on('submit', function(e){
        e.preventDefault();
        let form = $(this);
        let name = form.find('input[name="name"]').val().trim();
        if(!name) return;

        $.ajax({
            url: '<?= $CFG->wwwroot ?>/room/new',
            method: 'POST',
            data: {name: name},
            dataType: 'json',
            success: function(res){
                if(res.success){
                    showFloatingMsg(res.msg, 'success');
                    form.find('input[name="name"]').val('');
                    $('#roomsGrid').prepend(createRoomCardHtml(res.id, name, canManageRoom));
                    applyRoomFilters();
                } else showFloatingMsg(res.msg || 'عملیات ناموفق بود.', 'error');
            },
            error: function(){ showFloatingMsg('خطا در ارتباط با سرور.', 'error'); }
        });
    });

    // مشاهده مودال
    $(document).on('click', '.viewBtn', function(){
        let btn = $(this);
        $('#viewRoomName').text(btn.data('name'));
        $('#viewModal').fadeIn(200);
    });

    // ویرایش مودال
    $(document).on('click', '.editBtn', function(){
        let btn = $(this);
        $('#editRoomId').val(btn.data('id'));
        $('#editRoomName').val(btn.data('name'));
        $('#editModal').fadeIn(200);
    });

    $('#editRoomForm').on('submit', function(e){
        e.preventDefault();
        let id = $('#editRoomId').val();
        let name = $('#editRoomName').val().trim();
        if(!id || !name) return;

        $.ajax({
            url: '<?= $CFG->wwwroot ?>/room/edit/' + id,
            method: 'POST',
            data: {name: name},
            dataType: 'json',
            success: function(res){
                if(res.success){
                    showFloatingMsg(res.msg, 'success');

                    const card = $(`.editBtn[data-id="${id}"]`).closest('.room-card');
                    card.find('h3').text(name);

                    // آپدیت هم attribute و هم data برای همه دکمه‌ها
                    card.find('.editBtn, .viewBtn, .deleteBtn')
                        .attr('data-name', name)
                        .data('name', name);

                    $('#editModal').fadeOut(200);
                    applyRoomFilters();
                } else {
                    showFloatingMsg(res.msg || 'عملیات ناموفق بود.', 'error');
                }
            },

            error: function(){ showFloatingMsg('خطا در ارتباط با سرور.', 'error'); }
        });
    });

    // حذف مودال
    $(document).on('click', '.deleteBtn', function(){
        let btn = $(this);
        $('#deleteRoomId').val(btn.data('id'));
        $('#deleteRoomName').text(btn.data('name'));
        $('#confirmName').val('');
        $('#deleteModal').fadeIn(200);
    });

    $('#deleteRoomForm').on('submit', function(e){
        e.preventDefault();
        let id = $('#deleteRoomId').val();
        let name = $('#confirmName').val().trim();
        if(!id || !name) return;

        $.ajax({
            url: '<?= $CFG->wwwroot ?>/room/delete/' + id,
            method: 'POST',
            data: {name: name},
            dataType: 'json',
            success: function(res){
                if(res.success){
                    showFloatingMsg(res.msg, 'success');
                    $(`.deleteBtn[data-id="${id}"]`).closest('.room-card').remove();
                    $('#deleteModal').fadeOut(200);
                    applyRoomFilters();
                } else showFloatingMsg(res.msg || 'عملیات ناموفق بود.', 'error');
            },
            error: function(){ showFloatingMsg('خطا در ارتباط با سرور.', 'error'); }
        });
    });

    // جستجو
    function renderRoomPager(totalVisible) {
        if (roomShowAll) {
            $('#roomPager').empty();
            return 1;
        }
        const totalPages = Math.max(1, Math.ceil(totalVisible / roomPerPage));
        if (roomPage > totalPages) roomPage = totalPages;
        const pager = $('#roomPager');
        pager.empty();
        if (totalPages <= 1) return totalPages;

        const prevDisabled = roomPage <= 1 ? 'opacity-50 pointer-events-none' : '';
        const nextDisabled = roomPage >= totalPages ? 'opacity-50 pointer-events-none' : '';
        pager.append(`<button type="button" id="roomPrevPage" class="px-3 py-2 rounded-xl border border-slate-200 bg-white/80 ${prevDisabled}">قبلی</button>`);
        pager.append(`<span class="px-3 py-2 text-sm text-slate-600">صفحه ${roomPage} از ${totalPages}</span>`);
        pager.append(`<button type="button" id="roomNextPage" class="px-3 py-2 rounded-xl border border-slate-200 bg-white/80 ${nextDisabled}">بعدی</button>`);
        return totalPages;
    }

    function syncRoomToggleState() {
        $('#roomToggleAll').text(roomShowAll ? 'بازگشت به صفحه‌بندی' : 'نمایش همه');
    }

    function applyRoomFilters(resetPage = false) {
        if (resetPage) roomPage = 1;
        const search = ($('#roomSearch').val() || '').toLowerCase().trim();
        const matched = [];
        $('.room-card').each(function(){
            const card = $(this);
            const name = (card.data('name') || '').toString().toLowerCase();
            const matchedNow = !search || name.includes(search);
            card.toggle(false);
            if (matchedNow) matched.push(card);
        });
        const visibleCount = matched.length;
        $('#roomsEmptyState').toggleClass('hidden', visibleCount > 0);

        if (roomShowAll) {
            matched.forEach((card) => card.show());
            $('#roomPager').empty();
            $('#roomFilterCount').text(`نمایش همه ${visibleCount} مکان`);
            syncRoomToggleState();
            return;
        }

        renderRoomPager(visibleCount);
        const start = (roomPage - 1) * roomPerPage;
        const end = start + roomPerPage;
        matched.forEach((card, idx) => {
            card.toggle(idx >= start && idx < end);
        });
        $('#roomFilterCount').text(`نمایش ${visibleCount} مکان`);
        syncRoomToggleState();
    }

    $(document).on('click', '#roomPrevPage', function(){ roomPage -= 1; applyRoomFilters(); });
    $(document).on('click', '#roomNextPage', function(){ roomPage += 1; applyRoomFilters(); });
    $('#roomToggleAll').on('click', function(){
        roomShowAll = !roomShowAll;
        roomPage = 1;
        applyRoomFilters();
    });
    $('#roomSearch').on('input', function(){ applyRoomFilters(true); });
    applyRoomFilters();
});
</script>






















<style>
  .flash-highlight {
    animation: flash 2s ease-in-out;
  }

  @keyframes flash {
    0%   { background-color: transparent; }
    20% { background-color: #b8fdc3ff; }
    80% { background-color: #86ffa0ff; }
    100%  { background-color: transparent; }
  }
</style>











<script>
  window.addEventListener("DOMContentLoaded", () => {
    const hash = window.location.hash; 
    if (hash) {
      const target = document.querySelector(hash);
      if (target) {
        // اسکرول نرم
        target.scrollIntoView({ behavior: "smooth", block: "center" });

        // بعد از کمی تاخیر برای دیده شدن
        setTimeout(() => {
          target.classList.add("flash-highlight");

          // بعد از انیمیشن حذفش کن
          setTimeout(() => {
            target.classList.remove("flash-highlight");
          }, 2000);
        }, 500);
      }
    }
  });
</script>





<?php require_once __DIR__ . '/../layouts/footer.php'; ?>
