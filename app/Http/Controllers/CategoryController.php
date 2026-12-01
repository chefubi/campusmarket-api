<?php

namespace App\Http\Controllers;

use App\Models\Category;

class CategoryController extends Controller
{
    // GET /api/categories (public)
    public function index()
    {
        return Category::orderBy('name')->get(['id', 'name']);
    }
}
