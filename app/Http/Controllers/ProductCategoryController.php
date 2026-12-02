<?php

namespace App\Http\Controllers;

use App\Models\ProductCategory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Yajra\DataTables\DataTables;

class ProductCategoryController extends Controller
{
    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function listProductCategories()
    {
        $productCat = ProductCategory::with('department')->where('status', '>', 0)->orderBy('id', 'ASC')->get();

        return Datatables::of($productCat)
            ->addIndexColumn()
            ->addColumn('category_code', function ($productCat) {
                $category_code = '<span class="badge badge-pill badge-dark">' . $productCat->category_code . '</span>';

                return $category_code;
            })
            ->addColumn('department', function ($productCat) {
                return $productCat->department ? '<span class="badge badge-pill badge-info">' . e($productCat->department->name) . '</span>' : '<span class="text-muted">Unassigned</span>';
            })
            ->editColumn('status', function ($productCat) {
                $active = '<span class="badge badge-pill badge-success">Active</span>';
                $inactive = '<span class="badge badge-pill badge-dark">Inactive</span>';

                return (($productCat->status == 1) ? $active : $inactive);
            })
            ->addColumn('view', function ($productCat) {

                if (Auth::user()->hasPermissionTo('can-manage-product-categories') || Auth::user()->hasRole(['ADMIN','STORE'])) {

                    $url = route('product-category.show', $productCat->id);

                    return '<a href="' . $url . '" class="btn btn-success btn-sm" ><i class="fa fa-street-view"></i> View</a>';
                } else {

                    $label = '<span class="label label-warning">Not Allowed</span>';

                    return $label;
                }
            })
            ->addColumn('edit', function ($productCat) {

                if (Auth::user()->hasPermissionTo('can-manage-product-categories') || Auth::user()->hasRole(['ADMIN','STORE'])) {

                    $url = route('product-category.edit', $productCat->id);

                    return '<a href="' . $url . '" class="btn btn-info btn-sm" ><i class="fa fa-pencil"></i> Edit</a>';
                } else {

                    $label = '<span class="label label-warning">Not Allow</span>';

                    return $label;
                }
            })
            // ->addColumn('delete', function ($productCat) {

            //     if (Auth::user()->hasPermissionTo('user-delete') || Auth::user()->hasRole(['Super-Admin', 'Admin'])) {
            //         $id = $productCat->id;
            //         return '<button type="button" class="delete-modal btn btn-danger btn-sm" data-toggle="modal" data-id="' . $id . '" data-target="#deleteModal"><i class="fa fa-trash"></i> Delete</button>';
            //     } else {
            //         $label = '<span class="label label-danger">Not Allow</span>';
            //         return $label;
            //     }
            // })
            ->rawColumns(['category_code', 'department', 'status', 'view', 'edit'])
            ->make(true);
    }

    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function index()
    {
        return view('admin.productCategory.index');
    }

    /**
     * Show the form for creating a new resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function create()
    {
        $departments = \App\Models\Department::where('is_active', true)->orderBy('name')->get();

        return view('admin.productCategory.create', compact('departments'));
    }

    /**
     * Store a newly created resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response
     */
    public function store(Request $request)
    {
        $rules = [
            'category_name' => 'required|string|max:255',
            'category_code' => 'required|string|max:255',
            'category_description' => 'nullable|string|max:255',
            'department_id' => 'nullable|exists:departments,id',
        ];

        $v = validator()->make($request->all(), $rules);

        if ($v->fails()) {
            if (request()->expectsJson()) {
                return response()->json(['message' => $v->messages()->first(), 'errors' => $v->errors()], 422);
            }

            return redirect()->back()->withErrors($v)->withInput();
        } else {
            $category = new ProductCategory();
            $category->category_name = $request->category_name;
            $category->category_code = $request->category_code;
            $category->category_description = $request->category_description;
            $category->department_id = $request->department_id ?: null;
            $category->status = 1;

            if ($category->save()) {
                $msg = 'The ProductCategory ' . $request->category_name . ' was saved successfully.';

                if (request()->expectsJson()) {

                    return response()->json(['success' => true, 'message' => $msg]);

                }

                return redirect(route('product-category.index'))->withMessage($msg)->withMessageType('success');
            } else {

                $msg = 'Something is went wrong. But it seems it is not your input contact the system administrator';

                if (request()->expectsJson()) {

                    return response()->json(['success' => false, 'message' => $msg], 422);

                }

                return redirect()->back()->withInput()->withMessage($msg)->withMessageType('danger');
            }
        }
    }

    /**
     * Display the specified resource.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function show($id)
    {
        // $productCat = ProductCategory::whereId($id)->with(['products'])->first();
        // $options  = Status::whereVisible(1)->pluck('name', 'id')->all();

        $reqCat = ProductCategory::where('id', '=', $id)
            ->with(['products'])->get();

        // dd($reqCat[0]->products);
        return view('admin.productCategory.show', compact('reqCat'));
    }

    /**
     * Show the form for editing the specified resource.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function edit($id)
    {
        $productCat = ProductCategory::whereId($id)->first();
        $departments = \App\Models\Department::where('is_active', true)->orderBy('name')->get();

        return view('admin.productCategory.edit', compact('productCat', 'departments'));
    }

    /**
     * Update the specified resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function update(Request $request, $id)
    {
        $rules = [
            'category_name' => 'required|string|max:255',
            'category_code' => 'required|string|max:255',
            'category_description' => 'nullable|string|max:255',
            'department_id' => 'nullable|exists:departments,id',
        ];

        $v = validator()->make($request->all(), $rules);

        if ($v->fails()) {
            if (request()->expectsJson()) {
                return response()->json(['message' => $v->messages()->first(), 'errors' => $v->errors()], 422);
            }

            return redirect()->back()->withErrors($v)->withInput();
        } else {
            $category = ProductCategory::find($id);
            $category->category_name = $request->category_name;
            $category->category_code = $request->category_code;
            $category->category_description = $request->category_description;
            $category->department_id = $request->department_id ?: null;

            if ($category->save()) {
                $msg = 'The ProductCategory ' . $request->category_name . ' was updated successfully.';

                if (request()->expectsJson()) {

                    return response()->json(['success' => true, 'message' => $msg]);

                }

                return redirect(route('product-category.index'))->withMessage($msg)->withMessageType('success');
            } else {

                $msg = 'Something is went wrong. But it seems it is not your input contact the system administrator';

                if (request()->expectsJson()) {

                    return response()->json(['success' => false, 'message' => $msg], 422);

                }

                return redirect()->back()->withInput()->withMessage($msg)->withMessageType('danger')->withInput();
            }
        }
    }

    /**
     * Remove the specified resource from storage.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function destroy($id)
    {
        $productCat = ProductCategory::findOrFail($id);
        $productCat->delete();

        return response()->json($productCat);
    }
}
